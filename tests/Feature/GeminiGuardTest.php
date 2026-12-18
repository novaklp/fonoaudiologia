<?php

namespace Tests\Feature;

use App\Models\Usuario;
use App\Services\CobroExtractorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class GeminiGuardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $email = 'guard-admin@example.test'): Usuario
    {
        return Usuario::create([
            'usu_nombre' => 'Admin Guard QA',
            'usu_email' => $email,
            'usu_password' => 'GuardSoloQA123!',
            'usu_rol' => 'admin',
            'usu_activo' => true,
        ]);
    }

    private function fakePdf(string $tag): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            "op-{$tag}.pdf",
            "%PDF-1.4\n% {$tag}\n1 0 obj <<>> endobj\ntrailer <<>>\n%%EOF\n"
        );
    }

    private function fakeGeminiOk(): void
    {
        Http::fake(['*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'tipo_documento' => 'transferencia_bancaria',
                'fecha_acreditacion' => '2026-12-18',
                'banco' => 'BNA',
                'emisor_nombre' => 'OSDE',
                'emisor_cuit' => '30546741253',
                'referencia_bancaria' => 'OP-GUARD',
                'nro_op_oficial' => null,
                'nro_facturas_mencionadas' => [],
                'importe_bruto' => '21765.63',
                'retencion' => '0.00',
                'importe_neto' => '21765.63',
                'observaciones_detectadas' => null,
            ])]]]]],
        ], 200)]);
    }

    public function test_same_file_is_served_from_sha256_cache_without_second_api_call(): void
    {
        Cache::flush();
        $user = $this->admin();
        $this->actingAs($user);
        RateLimiter::clear('gemini:minute:'.$user->usu_id);

        config([
            'services.gemini.api_key' => 'fake-test-key',
            'services.gemini.model' => 'gemini-3-flash-preview',
            'services.gemini.per_minute_limit' => 10,
            'services.gemini.daily_limit' => 50,
            'services.gemini.cache_minutes' => 15,
        ]);
        $this->fakeGeminiOk();

        $file1 = $this->fakePdf('same-content');
        $file2 = $this->fakePdf('same-content');

        $first = app(CobroExtractorService::class)->extract($file1);
        $second = app(CobroExtractorService::class)->extract($file2);

        $this->assertTrue($first['ok']);
        $this->assertTrue($second['ok']);
        $this->assertSame('21765.63', $second['data']['importe_bruto']);
        Http::assertSentCount(1);
    }

    public function test_per_minute_rate_limit_blocks_excess_calls_before_hitting_gemini(): void
    {
        Cache::flush();
        $user = $this->admin();
        $this->actingAs($user);
        RateLimiter::clear('gemini:minute:'.$user->usu_id);

        config([
            'services.gemini.api_key' => 'fake-test-key',
            'services.gemini.model' => 'gemini-3-flash-preview',
            'services.gemini.per_minute_limit' => 2,
            'services.gemini.daily_limit' => 50,
            'services.gemini.cache_minutes' => 15,
        ]);
        $this->fakeGeminiOk();

        $extractor = app(CobroExtractorService::class);
        $this->assertTrue($extractor->extract($this->fakePdf('m1'))['ok']);
        $this->assertTrue($extractor->extract($this->fakePdf('m2'))['ok']);

        $blocked = $extractor->extract($this->fakePdf('m3'));
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('por minuto', (string) $blocked['error']);
        Http::assertSentCount(2);
    }

    public function test_global_daily_limit_and_kill_switch_block_across_users(): void
    {
        Cache::flush();
        $user1 = $this->admin('u1@example.test');
        $user2 = $this->admin('u2@example.test');
        RateLimiter::clear('gemini:minute:'.$user1->usu_id);
        RateLimiter::clear('gemini:minute:'.$user2->usu_id);

        config([
            'services.gemini.api_key' => 'fake-test-key',
            'services.gemini.model' => 'gemini-3-flash-preview',
            'services.gemini.per_minute_limit' => 10,
            'services.gemini.daily_limit' => 2,
            'services.gemini.cache_minutes' => 15,
        ]);
        $this->fakeGeminiOk();

        $extractor = app(CobroExtractorService::class);

        $this->actingAs($user1);
        $this->assertTrue($extractor->extract($this->fakePdf('d1'))['ok']);

        $this->actingAs($user2);
        $this->assertTrue($extractor->extract($this->fakePdf('d2'))['ok']);

        $blocked = $extractor->extract($this->fakePdf('d3'));
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('límite diario', (string) $blocked['error']);
        Http::assertSentCount(2);

        // Kill switch (daily_limit = 0)
        config(['services.gemini.daily_limit' => 0]);
        $killSwitch = $extractor->extract($this->fakePdf('d4'));
        $this->assertFalse($killSwitch['ok']);
        $this->assertStringContainsString('deshabilitado', (string) $killSwitch['error']);
        Http::assertSentCount(2);
    }
}
