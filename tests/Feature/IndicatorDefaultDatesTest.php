<?php

namespace Tests\Feature;

use App\Models\Indicator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndicatorDefaultDatesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'superadmin']));
    }

    private function assertDates(array $params, ?string $from, ?string $to, bool $custom): void
    {
        foreach (array_keys(Indicator::CATEGORIES) as $category) {
            $response = $this->get(route('indicators.index', ['categoria' => $category] + $params))->assertOk();
            $response->assertSee('name="from" value="'.$from.'"', false);
            $response->assertSee('name="to" value="'.$to.'"', false);
            $this->assertSame($custom, $response->viewData('filters')['custom'], "Categoria {$category}");
        }
    }

    public function test_every_category_defaults_to_the_current_year_and_day(): void
    {
        foreach ([
            '2026-12-28 10:00:00' => ['2026-01-01', '2026-12-28'],
            '2026-12-31 23:59:00' => ['2026-01-01', '2026-12-31'],
            '2027-01-01 00:01:00' => ['2027-01-01', '2027-01-01'],
            '2027-03-15 10:00:00' => ['2027-01-01', '2027-03-15'],
        ] as $now => [$from, $to]) {
            $this->travelTo(now()->parse($now));
            $this->assertDates([], $from, $to, false);
        }
    }

    public function test_dates_chosen_or_cleared_by_the_user_are_respected(): void
    {
        $this->assertDates(['from' => '2025-02-01', 'to' => '2025-06-30'], '2025-02-01', '2025-06-30', true);
        $this->assertDates(['from' => '2025-02-01'], '2025-02-01', null, true);
        $this->assertDates(['from' => '', 'to' => ''], null, null, true);
    }
}
