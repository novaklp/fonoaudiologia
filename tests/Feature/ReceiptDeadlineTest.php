<?php

namespace Tests\Feature;

use App\Models\CobroBancario;
use App\Models\ObraSocial;
use App\Services\ReceiptDeadline;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class ReceiptDeadlineTest extends TestCase
{
    private function row(array $context = ['requiere_recibo' => true, 'plazo_recibo_horas' => 48], ?string $at = '2026-11-20 17:30:00'): CobroBancario
    {
        return new CobroBancario(['cob_contexto' => $context, 'cob_acreditado_at' => $at]);
    }

    public function test_deadline_includes_weekend_and_is_presented_in_local_time(): void
    {
        $result = app(ReceiptDeadline::class)->inspect($this->row());
        $this->assertSame('2026-11-22 17:30:00', $result['deadline']->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', $result['deadline']->timezoneName);
        $this->assertSame('22/11/2026 14:30', $result['deadline']->timezone(config('consultorio.timezone'))->format('d/m/Y H:i'));
        $this->assertSame(48, $result['hours']);
    }

    public function test_catalog_change_does_not_reinterpret_the_snapshot(): void
    {
        $row = $this->row();
        $row->setRelation('os', new ObraSocial(['os_requiere_recibo' => false, 'os_plazo_recibo_horas' => 72]));
        $result = app(ReceiptDeadline::class)->inspect($row);
        $this->assertTrue($result['required']);
        $this->assertSame(48, $result['hours']);
    }

    public function test_incomplete_legacy_data_never_uses_current_coverage_or_midnight(): void
    {
        foreach ([$this->row([], '2026-11-20 17:30:00'), $this->row(['requiere_recibo' => true]), $this->row(['requiere_recibo' => true, 'plazo_recibo_horas' => 48], null)] as $row) {
            $row->setRelation('os', new ObraSocial(['os_requiere_recibo' => true, 'os_plazo_recibo_horas' => 48]));
            $result = app(ReceiptDeadline::class)->inspect($row);
            $this->assertSame('incomplete', $result['state']);
            $this->assertNull($result['deadline']);
        }
    }

    public function test_invalid_historical_hours_are_not_used(): void
    {
        foreach ([null, 0, -1, 8761, true, [], '48.5', 'abc'] as $hours) {
            $this->assertNull(app(ReceiptDeadline::class)->inspect($this->row(['requiere_recibo' => true, 'plazo_recibo_horas' => $hours]))['deadline']);
        }
    }

    public function test_not_required_is_historical_and_never_has_a_deadline(): void
    {
        $result = app(ReceiptDeadline::class)->inspect($this->row(['requiere_recibo' => false]));
        $this->assertSame('not_required', $result['state']);
        $this->assertNull($result['deadline']);
    }

    public function test_clock_boundary_and_elapsed_term_do_not_mutate_collection(): void
    {
        $row = $this->row();
        $before = $row->getAttributes();
        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22 17:30:00', 'UTC'));
            $this->assertSame('within_term', app(ReceiptDeadline::class)->inspect($row)['state']);
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-22 17:30:01', 'UTC'));
            $this->assertSame('elapsed', app(ReceiptDeadline::class)->inspect($row)['state']);
            $this->assertSame($before, $row->getAttributes());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_view_explains_date_without_claiming_delivery(): void
    {
        $this->blade('<x-receipt-deadline :collection="$row"/>', ['row' => $this->row()])
            ->assertSee('22/11/2026 14:30')->assertSee('48 horas corridas')->assertSee('no confirma envío ni recepción');
        $this->blade('<x-receipt-deadline :collection="$row"/>', ['row' => $this->row([])])
            ->assertSee('No se puede calcular')->assertDontSee('Fecha límite:');
    }
}
