<?php

namespace App\Http\Controllers;

use App\Models\ClinicHour;
use App\Models\Dentist;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClaryController extends Controller
{
    private const CONTACT_EMAIL = 'gudasorianodental@gmail.com';
    private const CONTACT_PHONE = '0926 233 7542';

    private const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => 'required|string|max:500']);
        $message = trim($data['message']);
        $q = mb_strtolower($message);

        $reply = $this->answer($q);

        if ($reply === null) {
            DB::table('bot_unanswered_queries')->insert(['query_text' => mb_substr($message, 0, 500)]);

            return response()->json(['reply' => $this->offTopicReply(), 'logged' => true]);
        }

        return response()->json(['reply' => $reply, 'logged' => false]);
    }

    private function answer(string $q): ?string
    {
        $clinic = $this->clinicName();

        // weighted intents — matched-word count × weight picks the best match
        $intents = [
            'greeting'    => ['/\b(hi|hello|hey|yo|good\s(morning|afternoon|evening)|kumusta|hello\s+clary)\b/ui', 3],
            'emergency'   => ['/\b(emergency|urgent|severe\s+(pain|toothache)|swelling|knocked\s*out|broken\s+tooth|bleeding)\b/ui', 6],
            'thanks'      => ['/\b(thanks|thank\s*you|salamat|appreciated?)\b/ui', 3],
            'bye'         => ['/\b(bye|goodbye|see\s*you|pa\s*lami|ingat)\b/ui', 2],
            'dentists'    => ['/\b(dentists?|doctor|dr\.?|available|availability|who\s+(can|will)\s+(see|treat)|slot)\b/ui', 5],
            'appointment' => ['/\b(appointments?|appoint|book|booking|reserve|visit|check[- ]?up|consultation)\b/ui', 5],
            'services'    => ['/\b(services?|treatments?|what\s+do\s+you\s+(do|offer)|offer|list)\b/ui', 4],
            'price'       => ['/\b(prices?|costs?|fees?|how\s+much|charge[sd]?|expensive|payments?|pay|installments?|promo|discount)\b/ui', 4],
            'hours'       => ['/\b(hours?|open|close[sd]?|closing|schedule|what\s+time|when\s+(are|do)\s+you)\b/ui', 4],
            'location'    => ['/\b(where|location|address|directions|find|contact|phone|call|email|number)\b/ui', 4],
        ];

        $best = null;
        $bestScore = 0;
        foreach ($intents as $key => [$re, $weight]) {
            if (preg_match($re, $q, $m)) {
                $score = count(preg_split('/\s+/', trim($m[0]))) * $weight;
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $key;
                }
            }
        }

        if ($best !== null) {
            return match ($best) {
                'greeting' => "Hi! I'm Clary, the assistant for {$clinic}. I can help with clinic hours, dentists, services, prices, and booking an appointment. What would you like to know?",
                'emergency' => "I'm sorry you're dealing with that! For a dental emergency like severe pain, swelling, or a knocked-out tooth, please call the clinic right away at ".self::CONTACT_PHONE." so we can see you as soon as possible. If it's life-threatening, go to the nearest hospital ER first.",
                'thanks' => "You're welcome! If you have any other questions about the clinic, I'm happy to help.",
                'bye' => "Take care, and see you at {$clinic}!",
                'dentists' => $this->dentistsReply($clinic),
                'appointment' => "You can book an appointment through our website — log in to your patient account and use the Book Appointment page (new patients can register first). You can also visit {$clinic} during office hours. For urgent concerns like severe pain or swelling, please call ".self::CONTACT_PHONE." ahead so we can prioritize you.",
                'services' => $this->servicesReply($clinic),
                'price' => $this->priceReply(),
                'hours' => $this->hoursReply($q),
                'location' => $this->locationReply($clinic),
            };
        }

        // service-specific answers (live from svc_services)
        $serviceReply = $this->serviceReply($q);
        if ($serviceReply !== null) {
            return $serviceReply;
        }

        // dental words we don't have a specific answer for → fallback, still in scope
        if (preg_match('/\b(tooth|teeth|dental|dentist|molar|cavity|pain|braces|oral|gum|clinic|guda|soriano)\b/ui', $q)) {
            return "I want to make sure I give you the right answer. Could you rephrase that? I can help with clinic hours, dentists, services, prices, or booking an appointment.";
        }

        return null;
    }

    private function locationReply(string $clinic): string
    {
        $address = Settings::get('clinic_address');

        return "{$clinic}".($address ? " — {$address}" : '')." — you can reach us at ".self::CONTACT_PHONE." or ".self::CONTACT_EMAIL.'. Visit our website for directions and our Facebook page (facebook.com/gudasorianodental) for updates.';
    }

    private function hoursReply(string $q): string
    {
        $hours = ClinicHour::orderBy('day_of_week')->get();
        $schedule = $this->formatHours($hours);

        // specific day asked? e.g. "are you open sunday?"
        foreach (self::DAY_NAMES as $dow => $name) {
            if (preg_match('/\b'.preg_quote(strtolower($name), '/').'s?\b/ui', $q)) {
                $row = $hours->firstWhere('day_of_week', $dow);
                if (! $row || $row->is_closed) {
                    return "We're closed on {$name}s. {$schedule} Walk-ins are welcome on open days, but booking ahead is recommended.";
                }

                return "Yes, we're open on {$name}s from {$this->fmtTime((string) $row->open_time)} to {$this->fmtTime((string) $row->close_time)}. {$schedule} Walk-ins are welcome, but booking ahead is recommended.";
            }
        }

        if (preg_match('/\b(today|now|currently|right\s+now)\b/ui', $q)) {
            $today = (int) now()->dayOfWeek;
            $row = $hours->firstWhere('day_of_week', $today);

            if (! $row || $row->is_closed) {
                return "We're closed today ({$this->dayName($today)}). {$schedule} Walk-ins are welcome on open days, but booking ahead is recommended.";
            }

            $now = now()->format('H:i:s');
            $open = substr((string) $row->open_time, 0, 8);
            $close = substr((string) $row->close_time, 0, 8);
            if ($now >= $open && $now <= $close) {
                return "Yes, we're open right now until {$this->fmtTime($close)} today ({$this->dayName($today)}). {$schedule}";
            }

            return "We're not open at this moment, but today ({$this->dayName($today)}) we open at {$this->fmtTime($open)} and close at {$this->fmtTime($close)}. {$schedule}";
        }

        return "We're open {$schedule} Walk-ins are welcome, but booking ahead is recommended.";
    }

    private function formatHours($hours): string
    {
        if ($hours->isEmpty()) {
            return '';
        }

        $parts = [];
        $group = null;

        $flush = function () use (&$parts, &$group) {
            if ($group === null) {
                return;
            }
            $days = $group['start'] === $group['end']
                ? $this->dayName($group['start'])
                : $this->dayName($group['start']).'–'.$this->dayName($group['end']);
            $parts[] = "{$days} {$group['label']}";
            $group = null;
        };

        foreach ($hours as $row) {
            $day = (int) $row->day_of_week;
            $label = $row->is_closed
                ? 'closed'
                : $this->fmtTime((string) $row->open_time).'–'.$this->fmtTime((string) $row->close_time);

            if ($group !== null && $group['label'] === $label && $day === $group['end'] + 1) {
                $group['end'] = $day;
                continue;
            }
            $flush();
            $group = ['start' => $day, 'end' => $day, 'label' => $label];
        }
        $flush();

        return '('.implode('; ', $parts).').';
    }

    private function fmtTime(string $time): string
    {
        $t = strtotime(substr($time, 0, 8));

        return $t === false ? substr($time, 0, 5) : date('g:i A', $t);
    }

    private function dayName(int $day): string
    {
        return self::DAY_NAMES[$day] ?? '';
    }

    private function dentistsReply(string $clinic): string
    {
        $dentists = Dentist::with('user')->where('is_accepting_bookings', true)->get();

        if ($dentists->isEmpty()) {
            return "Our dentists' schedules are being updated right now. Please call ".self::CONTACT_PHONE." or visit {$clinic} during office hours and our staff will be happy to assist you.";
        }

        $names = $dentists->map(fn ($d) => 'Dr. '.$d->user->full_name)->implode("\n• ");

        return "Yes! Our dentists are accepting bookings right now:\n• {$names}\nYou can book an appointment through our website or visit the clinic during office hours.";
    }

    private function servicesReply(string $clinic): string
    {
        $categories = ServiceCategory::with(['services' => fn ($q) => $q->bookable()])
            ->get()
            ->filter(fn ($c) => $c->services->isNotEmpty())
            ->pluck('category_name');

        if ($categories->isEmpty()) {
            return "We offer a full range of dental services at {$clinic}. Ask me about a specific treatment, or book a consultation for a personalized plan.";
        }

        return "We offer a full range of dental services:\n• ".$categories->implode("\n• ").
            "\nAsk me about any specific treatment for details and pricing, or book a consultation to get a personalized plan.";
    }

    private function priceReply(): string
    {
        $min = Settings::int('installment_min_amount');
        $reply = "Pricing depends on the treatment and materials used. A consultation is the best way to get an accurate estimate — our dentist will examine you and discuss options.";

        if ($min > 0) {
            $reply .= "\n\nGood news: services of ₱".number_format($min).' and up can be paid in monthly installments.';
        }

        return $reply;
    }

    /**
     * Service-specific Q&A. Each entry maps keywords to a LIKE term on
     * svc_services.service_name so the answer can quote live pricing.
     */
    private function serviceReply(string $q): ?string
    {
        $kb = [
            ['/braces|orthodont/', '%brace%', 'Orthodontic braces straighten teeth over several months. We offer traditional and clear options — the dentist will recommend what fits your case during a consultation.'],
            ['/whiten|bleach/', '%whiten%', 'Teeth whitening is a quick, safe way to brighten your smile — usually done in a single visit.'],
            ['/inlay|onlay/', '%inlay%', 'Inlays and onlays are conservative restorations for cavities too large for fillings but smaller than crowns.'],
            ['/clean|scaling|prophylaxis/', '%clean%', 'Professional cleaning removes plaque and stains and is recommended every 6 months.'],
            ['/crown/', '%crown%', 'A crown is a tooth-colored cap that restores a damaged or root-canal-treated tooth.'],
            ['/bridge/', '%bridge%', 'A bridge replaces one or more missing teeth using the neighboring teeth as support.'],
            ['/denture/', '%denture%', null],
            ['/root\s*canal|endodont/', '%root%', 'Root canal treatment saves an infected tooth by removing the damaged nerve and sealing the canal.'],
            ['/extract|pull\s+(out|a\s+)?tooth/', '%extract%', 'Tooth extraction is done gently under local anesthesia when a tooth can\'t be saved.'],
            ['/implant/', '%implant%', 'Dental implants are a durable, permanent option for replacing missing teeth.'],
            ['/veneer/', '%veneer%', 'Veneers are thin tooth-colored shells that correct chips, gaps, and discoloration.'],
            ['/sealant/', '%sealant%', 'Sealants are a protective coating applied to children\'s molars to prevent cavities.'],
            ['/gum|periodont/', '%gum%', 'Gum treatment addresses gingivitis and periodontitis to keep your gums and teeth healthy.'],
            ['/filling|fillings/', '%filling%', 'Fillings restore teeth damaged by cavities using tooth-colored material.'],
        ];

        foreach ($kb as [$re, $like, $text]) {
            if (! preg_match($re.'ui', $q)) {
                continue;
            }

            $service = Service::bookable()->where('service_name', 'like', $like)->orderBy('service_id')->first();
            $answer = $text ?? $this->genericServiceText($service?->service_name);

            if ($service) {
                $answer .= "\n\n{$service->service_name} — {$service->price_label}, about {$service->duration_label}.";
            }

            return $answer."\n\nWould you like to book an appointment for this?";
        }

        return null;
    }

    private function genericServiceText(?string $name): string
    {
        return $name
            ? "We offer {$name} at our clinic."
            : 'We offer this treatment at our clinic.';
    }

    private function offTopicReply(): string
    {
        return "I'm Clary, the ".Settings::get('clinic_name')." assistant — I can only help with questions about our dental clinic (hours, dentists, services, prices, bookings). Could you ask me something about the clinic instead?";
    }

    private function clinicName(): string
    {
        return Settings::get('clinic_name');
    }
}
