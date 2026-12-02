<?php
namespace Tests\Unit;

use App\Services\RaW143StripeSealedEvidenceFingerprintPreflight;
use App\Services\RaW143StripeSealedIntegrityReceiptPreflight;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Encryption\Encrypter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RaW143StripeSealedIntegrityReceiptPreflightTest extends TestCase
{
    private Capsule $capsule;
    private Encrypter $crypt;
    private RaW143StripeSealedIntegrityReceiptPreflight $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->capsule = new Capsule();
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'f24_test');
        $db = $this->db();
        $db->getSchemaBuilder()->create('ra_stripe_payment_attempts', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->string('stripe_payment_intent_id')->nullable(); $t->string('stripe_checkout_session_id')->nullable();
        });
        $db->getSchemaBuilder()->create('ra_stripe_settings', function ($t) {
            $t->increments('id'); $t->unsignedInteger('ra_shop_id'); $t->string('mode');
            $t->boolean('enabled'); $t->text('secret_key_encrypted')->nullable();
        });
        $this->crypt = new Encrypter(random_bytes(32), 'aes-256-cbc');
        $db->table('ra_stripe_payment_attempts')->insert([
            ['id' => 17, 'ra_shop_id' => 4, 'mode' => 'test', 'stripe_payment_intent_id' => 'pi_ABC123', 'stripe_checkout_session_id' => 'cs_test_ABC123'],
            ['id' => 18, 'ra_shop_id' => 5, 'mode' => 'test', 'stripe_payment_intent_id' => 'pi_OTHER', 'stripe_checkout_session_id' => 'cs_test_OTHER'],
            ['id' => 19, 'ra_shop_id' => 4, 'mode' => 'live', 'stripe_payment_intent_id' => 'pi_LIVE', 'stripe_checkout_session_id' => 'cs_live_LIVE'],
        ]);
        $db->table('ra_stripe_settings')->insert([
            ['id' => 1, 'ra_shop_id' => 4, 'mode' => 'test', 'enabled' => 1, 'secret_key_encrypted' => $this->crypt->encryptString('sk_test_VALID123')],
            ['id' => 2, 'ra_shop_id' => 5, 'mode' => 'test', 'enabled' => 1, 'secret_key_encrypted' => $this->crypt->encryptString('sk_test_OTHER456')],
        ]);
        $this->subject = new RaW143StripeSealedIntegrityReceiptPreflight($db, $this->crypt);
    }
    private function db(): \Illuminate\Database\ConnectionInterface { return $this->capsule->getConnection('f24_test'); }
    private function expected(): array { return ['shop_id' => 4, 'attempt_id' => 17, 'payment_intent_id' => 'pi_ABC123']; }
    private function pages(): array
    {
        return ['charges' => [['data' => [['id' => 'ch_123', 'payment_intent' => 'pi_ABC123', 'livemode' => false, 'refunded' => false, 'disputed' => false, 'amount_refunded' => 0]], 'has_more' => false]],
            'refunds' => [['data' => [], 'has_more' => false]], 'disputes' => [['data' => [], 'has_more' => false]]];
    }
    private function recorded(?array $pages = null): array
    {
        $r = (new RaW143StripeSealedEvidenceFingerprintPreflight($this->db(), $this->crypt))
            ->inspect(4, 17, $this->expected(), $pages ?? $this->pages());
        return ['version' => $r['evidence_fingerprint_version'], 'sha256' => $r['evidence_fingerprint_sha256'],
            'identity' => $this->expected(), 'counts' => $r['evidence_item_counts']];
    }
    private function check(?array $recorded = null, ?array $pages = null, ?array $expected = null, int $shop = 4, int $attempt = 17, int $pageLimit = 20, int $pageSize = 100): array
    {
        return $this->subject->inspect($shop, $attempt, $expected ?? $this->expected(), $pages ?? $this->pages(), $recorded ?? $this->recorded(), $pageLimit, $pageSize);
    }
    private function rejects(array $recorded, ?array $pages = null, ?array $expected = null, int $shop = 4, int $attempt = 17, int $pageLimit = 20, int $pageSize = 100): void
    {
        try { $this->check($recorded, $pages, $expected, $shop, $attempt, $pageLimit, $pageSize); self::fail('Expected rejection'); }
        catch (RuntimeException $e) { self::assertSame('Sealed integrity receipt preflight failed closed.', $e->getMessage()); self::assertNull($e->getPrevious()); }
    }
    public function test_receipt_is_allowlisted_and_has_no_authority(): void
    {
        $r = $this->check();
        self::assertSame(['receipt_version', 'identity', 'evidence_fingerprint_version', 'evidence_fingerprint_sha256',
            'evidence_item_counts', 'offline_integrity_checks_passed', 'receipt_untrusted', 'receipt_proves_authenticity',
            'receipt_proves_completeness', 'read_only_preflight', 'network_requests_performed', 'database_origin_proven',
            'authenticated_retrieval_proven', 'stripe_filter_scope_proven', 'financial_settlement_verified',
            'stock_release_authorized', 'stock_consumption_authorized', 'handover_authorized', 'live_payments_enabled'], array_keys($r));
        self::assertSame('w143-f24-v1', $r['receipt_version']);
        self::assertSame($this->expected(), $r['identity']);
        self::assertSame(['charges' => 1, 'refunds' => 0, 'disputes' => 0], $r['evidence_item_counts']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $r['evidence_fingerprint_sha256']);
        foreach (['offline_integrity_checks_passed', 'receipt_untrusted', 'read_only_preflight'] as $flag) self::assertTrue($r[$flag]);
        foreach (['receipt_proves_authenticity', 'receipt_proves_completeness', 'network_requests_performed',
            'database_origin_proven', 'authenticated_retrieval_proven', 'stripe_filter_scope_proven',
            'financial_settlement_verified', 'stock_release_authorized', 'stock_consumption_authorized',
            'handover_authorized', 'live_payments_enabled'] as $flag) self::assertFalse($r[$flag]);
        self::assertArrayNotHasKey('audit', $r);
        self::assertArrayNotHasKey('pages', $r);
        self::assertStringNotContainsString('sk_test_VALID123', json_encode($r));
    }
    public function test_deterministic_receipt(): void { self::assertSame($this->check(), $this->check()); }
    public function test_tight_bounds_allowed(): void { self::assertTrue($this->check(pageLimit: 1, pageSize: 1)['offline_integrity_checks_passed']); }
    public function test_changed_amount_rejected(): void { $p = $this->pages(); $p['charges'][0]['data'][0]['amount'] = 500; $this->rejects($this->recorded(), $p); }
    public function test_wrong_digest_rejected(): void { $x = $this->recorded(); $x['sha256'] = str_repeat('0', 64); $this->rejects($x); }
    public function test_wrong_counts_rejected(): void { $x = $this->recorded(); $x['counts']['charges'] = 2; $this->rejects($x); }
    public function test_inconsistent_matching_evidence_rejected(): void { $p = $this->pages(); $p['charges'][0]['data'][0]['status'] = 'pending'; $this->rejects($this->recorded($p), $p); }
    public function test_refund_rejected(): void { $p = $this->pages(); $p['refunds'][0]['data'][] = ['id' => 're_123', 'payment_intent' => 'pi_ABC123', 'livemode' => false, 'charge' => 'ch_123']; $this->rejects($this->recorded($p), $p); }
    public function test_wrong_recorded_identity_rejected(): void { $x = $this->recorded(); $x['identity']['shop_id'] = 5; $this->rejects($x); }
    public function test_cross_shop_rejected(): void { $this->rejects($this->recorded(), shop: 4, attempt: 18); }
    public function test_live_attempt_rejected(): void { $this->rejects($this->recorded(), shop: 4, attempt: 19); }
    public function test_malformed_evidence_rejected(): void { $p = $this->pages(); $p['charges'][0]['data'][0]['x'] = new \stdClass(); $this->rejects($this->recorded(), $p); }
    public function test_invalid_page_bounds_rejected(): void { $this->rejects($this->recorded(), pageLimit: 101); }
    public function test_bad_ciphertext_rejected(): void { $x = $this->recorded(); $this->db()->table('ra_stripe_settings')->where('id', 1)->update(['secret_key_encrypted' => 'bad']); $this->rejects($x); }
    public function test_no_database_mutation(): void
    {
        $beforeA = $this->db()->table('ra_stripe_payment_attempts')->get()->toJson();
        $beforeS = $this->db()->table('ra_stripe_settings')->get()->toJson();
        $this->check();
        self::assertSame($beforeA, $this->db()->table('ra_stripe_payment_attempts')->get()->toJson());
        self::assertSame($beforeS, $this->db()->table('ra_stripe_settings')->get()->toJson());
    }
}
