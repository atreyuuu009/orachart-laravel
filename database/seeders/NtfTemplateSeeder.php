<?php

namespace Database\Seeders;

use App\Models\EmailTemplate;
use App\Models\Discount;
use Illuminate\Database\Seeder;

/** Replaces the TODO bodies from the SQL seed with real templates. Placeholders use {name}. */
class NtfTemplateSeeder extends Seeder
{
    public function run(): void
    {
        Discount::updateOrCreate(['discount_name' => 'Student'], ['discount_percent' => 20.00, 'is_active' => 1]);
        $templates = [
            'appointment_rescheduled' => ['Your appointment has been rescheduled', <<<'HTML'
<p>Hi {patient_name},</p><p>Your appointment for {service} with {dentist} has been rescheduled.</p><p>Previous time: {old_date} at {old_time}<br>New time: {date} at {time}</p><p><a href="{action_url}">View My Appointments</a></p>
HTML],
            'verify_email' => ['Verify your OraChart account', <<<'HTML'
<p>Hi {first_name},</p><p>Thanks for registering with {clinic_name}. Please confirm your e-mail address to activate your account. This link is valid for 24 hours.</p><p style="margin:24px 0;"><a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">Verify my e-mail</a></p><p style="color:#6b7280;font-size:13px;">If you did not create this account, you can ignore this message.</p>
HTML],
            'reset_password' => ['Reset your OraChart password', <<<'HTML'
<p>Hi {first_name},</p><p>We received a request to reset your password. The link below is valid for {expires_minutes} minutes.</p><p style="margin:24px 0;"><a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">Choose a new password</a></p><p style="color:#6b7280;font-size:13px;">If you did not request this, no action is needed.</p>
HTML],
            'booking_received' => ['We received your booking request', <<<'HTML'
<p>Hi {patient_name},</p><p>We received your appointment request. The clinic will review it and e-mail you once it is confirmed.</p><table style="margin:12px 0;border-collapse:collapse;"><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Procedure</td><td><strong>{service}</strong></td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Dentist</td><td>{dentist}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Date</td><td>{date}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Time</td><td>{time}</td></tr></table>
HTML],
            'booking_confirmed' => ['Your appointment is confirmed', <<<'HTML'
<p>Hi {patient_name},</p><p>Your appointment at {clinic_name} is confirmed.</p><table style="margin:12px 0;border-collapse:collapse;"><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Procedure</td><td><strong>{service}</strong></td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Dentist</td><td>{dentist}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Date</td><td>{date}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Time</td><td>{time}</td></tr></table><p>Please arrive {arrive_minutes} minutes before your scheduled time.</p><p>Need to change plans? Log in and open My Appointments.</p>
HTML],
            'booking_rejected' => ['Your appointment request was declined', <<<'HTML'
<p>Hi {patient_name},</p><p>Unfortunately we could not accept your request for {service} on {date} at {time}.</p><p>Reason: {reason}</p><p>Please book another time that works for you.</p><p style="margin:24px 0;"><a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">Book again</a></p>
HTML],
            'appointment_cancelled' => ['Your appointment was cancelled', <<<'HTML'
<p>Hi {patient_name},</p><p>Your appointment for {service} on {date} at {time} was cancelled.</p><p>Reason: {reason}</p><p>You are welcome to book a new time at any point.</p><p style="margin:24px 0;"><a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">Book a new time</a></p>
HTML],
            'appointment_reminder' => ['Appointment reminder', <<<'HTML'
<p>Hi {patient_name},</p><p>This is a friendly reminder of your upcoming appointment.</p><table style="margin:12px 0;border-collapse:collapse;"><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Procedure</td><td><strong>{service}</strong></td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Dentist</td><td>{dentist}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Date</td><td>{date}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Time</td><td>{time}</td></tr></table><p>Please arrive {arrive_minutes} minutes early.</p><p style="margin:24px 0;"><a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">View my appointments</a></p>
HTML],
            'treatment_reminder' => ['Your next treatment visit', <<<'HTML'
<p>Hi {patient_name},</p><p>Your next treatment visit is coming up.</p><table style="margin:12px 0;border-collapse:collapse;"><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Procedure</td><td><strong>{service}</strong></td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Dentist</td><td>{dentist}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Date</td><td>{date}</td></tr><tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Time</td><td>{time}</td></tr></table><p>Please arrive {arrive_minutes} minutes early.</p><p style="margin:24px 0;"><a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">View my appointments</a></p>
HTML],
            'post_treatment_thank_you' => ['Thank you for visiting us', <<<'HTML'
<p>Hi {patient_name},</p><p>Thank you for visiting {clinic_name}. We hope to see you again!</p><p>If you notice anything unusual after your {service}, please contact the clinic.</p>
HTML],
            'recall_reminder' => ['Time for your routine check-up', <<<'HTML'
<p>Hi {patient_name},</p><p>It has been a while since your last visit. It may be time for your routine dental cleaning and check-up.</p><p style="margin:24px 0;"><a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">Book my next visit</a></p>
HTML],
            'schedule_changed' => ['Clinic Schedule Update: Your appointment needs rescheduling', <<<'HTML'
<p>Dear {patient_name},</p>
<p>We sincerely apologize for the inconvenience, but due to a clinic schedule change, we are unable to accommodate your scheduled appointment:</p>
<table style="margin:12px 0;border-collapse:collapse;">
  <tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Procedure:</td><td><strong>{service}</strong></td></tr>
  <tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Dentist:</td><td>{dentist}</td></tr>
  <tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Date:</td><td>{date}</td></tr>
  <tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Time:</td><td>{time}</td></tr>
  <tr><td style="padding:4px 14px 4px 0;color:#6b7280;">Reason for closure:</td><td><strong>{reason}</strong></td></tr>
</table>
<p style="background:#fef3c7;border-left:4px solid #f59e0b;padding:12px;margin:16px 0;color:#92400e;">
  <strong>No Penalty:</strong> Because this schedule change was initiated by the clinic, you may reschedule to any open slot or cancel at your convenience with <strong>zero penalty or fees</strong>. Booking notice restrictions have also been waived for your rescheduled visit.
</p>
<p style="margin:24px 0;">
  <a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;margin-right:10px;">Reschedule appointment</a>
  <a href="{cancel_url}" style="background:#dc2626;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">View cancellation options</a>
</p>
<p style="color:#6b7280;font-size:13px;">If you have any questions or require urgent assistance, please contact the clinic directly.</p>
HTML],
            'schedule_changed_reminder' => ['Second Reminder: Please reschedule your appointment with {clinic_name}', <<<'HTML'
<p>Dear {patient_name},</p>
<p>This is a second reminder regarding your appointment for <strong>{service}</strong> originally scheduled on <strong>{date} at {time}</strong> with {dentist}.</p>
<p>We previously notified you that the clinic schedule changed due to: <strong>{reason}</strong>.</p>
<p>We have not received your new schedule yet. Please choose a new date and time or cancel at your convenience:</p>
<p style="background:#fef3c7;border-left:4px solid #f59e0b;padding:12px;margin:16px 0;color:#92400e;">
  <strong>Zero Penalty:</strong> Because this schedule change was initiated by the clinic, you may reschedule to any open slot or cancel with <strong>zero penalty or fees</strong>. Booking notice and daily capacity restrictions have been waived for your rescheduled appointment.
</p>
<p style="margin:24px 0;">
  <a href="{action_url}" style="background:#243b8f;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;margin-right:10px;">Reschedule appointment</a>
  <a href="{cancel_url}" style="background:#dc2626;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600;display:inline-block;">View cancellation options</a>
</p>
<p style="color:#6b7280;font-size:13px;">Our clinic staff will also be reaching out to you directly by phone to assist you if needed.</p>
HTML],
            'payment_verified' => ['Your payment has been verified', <<<'HTML'
<p>Hi {first_name},</p><p>Your payment of ₱{amount_paid} {payment_context} has been verified by {clinic_name}.</p><p>Bill total: ₱{total_amount}<br>Outstanding balance: ₱{balance_amount}<br>Receipt: {receipt_number}</p>
HTML],
            'payment_rejected' => ['We could not verify your payment', <<<'HTML'
<p>Hi {first_name},</p><p>We could not verify your payment of ₱{amount_paid} {payment_context} for your bill at {clinic_name}.</p><p>Reason: {reason}</p><p>Outstanding balance: ₱{balance_amount}. Please contact the clinic for next steps. If this was an installment payment, sign in and <a href="{app_url}/my-installments">upload a corrected proof</a>.</p>
HTML],
            'installment_due' => ['Installment payment reminder', <<<'HTML'
<p>Hi {first_name},</p><p>Installment {installment_number} of {months} for {service} is due {due_date}. Amount due: ₱{amount}.</p><p><a href="{action_url}">View your installment plan and payment instructions</a></p>
HTML],
            'installment_overdue' => ['Installment payment overdue', <<<'HTML'
<p>Hi {first_name},</p><p>Installment {installment_number} of {months} for {service}, due {due_date}, is now 7 days overdue. Current amount due: ₱{amount}. This includes a late fee of ₱{late_fee}.</p><p>Please sign in to view your schedule or contact the clinic if you need an adjustment.</p><p><a href="{action_url}">View your installment plan</a></p>
HTML],
            'installment_schedule_changed' => ['Your installment schedule was adjusted', <<<'HTML'
<p>Hi {first_name},</p><p>Your installment schedule for {service} was adjusted by the clinic.</p><p>{change_message}</p><p><a href="{action_url}">View your current schedule</a></p>
HTML],
            'installment_approved' => ['Your installment plan is ready', <<<'HTML'
<p>Hi {first_name},</p><p>Your installment plan for {service} is ready. Your clinic down payment has been recorded, and the remaining balance is ₱{net_amount} over {months} monthly payments.</p><p><a href="{action_url}">View your payment schedule</a></p>
HTML],
            'installment_rejected' => ['Your installment request was declined', <<<'HTML'
<p>Hi {first_name},</p><p>Your installment request for {service} was declined.</p><p>Reason: {reason}</p>
HTML],
        ];

        foreach ($templates as $key => [$subject, $html]) {
            EmailTemplate::updateOrCreate(['template_key' => $key], ['subject' => $subject, 'body_html' => $html, 'is_active' => 1]);
        }
    }
}
