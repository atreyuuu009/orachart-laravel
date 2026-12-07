<?php

namespace Tests\Unit;

use App\Models\Service;
use App\Services\DurationResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DurationResolverTest extends TestCase
{
    use DatabaseTransactions;

    private function service(string $name): Service
    {
        return Service::where('service_name', $name)->firstOrFail();
    }

    private function resolver(): DurationResolver
    {
        return app(DurationResolver::class);
    }

    public function test_simple_extraction_modifiers(): void
    {
        $svc = $this->service('Simple Extraction');

        $this->assertSame(40, $this->resolver()->resolve($svc, []));
        $this->assertSame(50, $this->resolver()->resolve($svc, ['tooth_group' => 'molar']));
        $this->assertSame(65, $this->resolver()->resolve($svc, ['condition' => 'fractured']));
        $this->assertSame(60, $this->resolver()->resolve($svc, ['teeth' => 2]));
        $this->assertSame(95, $this->resolver()->resolve($svc, [
            'tooth_group' => 'molar', 'condition' => 'fractured', 'teeth' => 2,
        ]));
    }

    public function test_open_flap_extraction_modifiers(): void
    {
        $svc = $this->service('Open Flap Extraction');

        $this->assertSame(75, $this->resolver()->resolve($svc, ['tooth_group' => 'molar']));
        $this->assertSame(85, $this->resolver()->resolve($svc, ['teeth' => 2]));
        $this->assertSame(100, $this->resolver()->resolve($svc, ['tooth_group' => 'molar', 'teeth' => 2]));
    }

    public function test_wisdom_tooth_rules(): void
    {
        $erupted = $this->service('Erupted Wisdom Tooth Extraction');
        $impacted = $this->service('Impacted Wisdom Tooth Extraction');

        $this->assertSame(80, $this->resolver()->resolve($erupted, ['condition' => 'fractured']));
        $this->assertSame(90, $this->resolver()->resolve($impacted, ['tooth_group' => 'molar']));
        $this->assertSame(120, $this->resolver()->resolve($impacted, ['condition' => 'bony_impacted']));
    }

    public function test_filling_rules_use_category_and_surfaces(): void
    {
        $posterior = $this->service('Filling - Posterior (Molars)');
        $anterior = $this->service('Filling - Anterior');

        $this->assertSame(30, $this->resolver()->resolve($anterior, []));
        $this->assertSame(40, $this->resolver()->resolve($posterior, ['tooth_group' => 'molar']));
        $this->assertSame(40, $this->resolver()->resolve($posterior, ['surfaces' => 2]));
        $this->assertSame(50, $this->resolver()->resolve($posterior, ['tooth_group' => 'molar', 'surfaces' => 2]));
    }

    public function test_root_canal_rules(): void
    {
        $svc = $this->service('Root Canal Therapy');

        $this->assertSame(75, $this->resolver()->resolve($svc, ['tooth_group' => 'premolar']));
        $this->assertSame(90, $this->resolver()->resolve($svc, ['tooth_group' => 'molar']));
        $this->assertSame(75, $this->resolver()->resolve($svc, ['canals' => 2]));
        $this->assertSame(105, $this->resolver()->resolve($svc, ['tooth_group' => 'molar', 'canals' => 2]));
    }

    public function test_crown_and_veneer_unit_rules(): void
    {
        $crown = $this->service('Crown/Bridge - Zirconia');
        $veneer = $this->service('Veneer - E-Max');

        $this->assertSame(60, $this->resolver()->resolve($crown, []));
        $this->assertSame(80, $this->resolver()->resolve($crown, ['units' => 2]));
        $this->assertSame(100, $this->resolver()->resolve($veneer, ['units' => 3]));
    }

    public function test_rounds_up_to_next_five_minutes(): void
    {
        $svc = $this->service('Simple Extraction');
        config(['duration_rules.services.Simple Extraction.modifiers.per_extra_teeth' => 7]);

        // 40 + one extra tooth (7) = 47 -> rounded up to 50.
        $this->assertSame(50, $this->resolver()->resolve($svc, ['teeth' => 2]));
    }

    public function test_caps_long_results(): void
    {
        $svc = $this->service('Open Flap Extraction');

        // 60 + 19 extra teeth * 25 = 535, capped at 180.
        $this->assertSame(180, $this->resolver()->resolve($svc, ['teeth' => 20]));
    }

    public function test_not_sure_and_unknown_values_add_nothing(): void
    {
        $svc = $this->service('Simple Extraction');

        $this->assertSame(40, $this->resolver()->resolve($svc, [
            'tooth_group' => 'not_sure', 'condition' => 'not_sure', 'teeth' => 1,
        ]));
        $this->assertSame(40, $this->resolver()->resolve($svc, [
            'tooth_group' => 'made_up', 'condition' => 'unknown',
        ]));
    }

    public function test_services_without_rules_keep_their_old_duration(): void
    {
        $svc = $this->service('Cleaning (Oral Prophylaxis)');

        $this->assertFalse($this->resolver()->hasRules($svc));
        $this->assertSame((int) $svc->duration_minutes, $this->resolver()->resolve($svc, ['tooth_group' => 'molar']));
    }
}
