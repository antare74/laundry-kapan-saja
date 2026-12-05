<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StorePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake();
        $this->owner = User::where('email', 'owner@berkahlaundry.id')->firstOrFail();
        $this->branch = Branch::withoutGlobalScopes()->where('tenant_id', $this->owner->tenant_id)->where('is_main', true)->firstOrFail();
    }

    private function pngDataUrl(): string
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function updateBranch(array $extra): TestResponse
    {
        return $this->actingAs($this->owner)->postJson("/api/workspace/branches/{$this->branch->id}/update", [
            'name' => $this->branch->name,
            'code' => $this->branch->code,
            'address' => $this->branch->address ?? 'Jl. Uji',
            'phone_wa' => $this->branch->phone_wa ?? '081200000000',
            ...$extra,
        ]);
    }

    public function test_owner_sets_qris_and_bank_account_shown_on_unpaid_receipt_only(): void
    {
        $qrisUrl = $this->updateBranch([
            'bank_name' => 'BCA',
            'bank_account_number' => '123 456 7890',
            'bank_account_holder' => 'Bu Berkah',
            'qris_image' => $this->pngDataUrl(),
        ])->assertOk()->assertJsonPath('branch.bank_account_number', '123 456 7890')->json('branch.qris_url');

        $this->assertNotNull($qrisUrl);
        $this->get($qrisUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

        // Tanpa kunci yang benar, QRIS cabang tidak bisa dipanen dengan menebak ID.
        $this->get("/qris/{$this->branch->id}/".str_repeat('0', 20))->assertNotFound();
        $this->get("/qris/{$this->branch->id}")->assertNotFound();

        $unpaid = Order::withoutGlobalScopes()->where('branch_id', $this->branch->id)->where('payment_status', 'unpaid')->where('process_status', '!=', 'voided')->firstOrFail();
        $this->get("/nota/{$unpaid->public_tracking_token}")->assertOk()
            ->assertSee('Bayar Non-Tunai')
            ->assertSee('123 456 7890')
            ->assertSee($qrisUrl, false);

        $paid = Order::withoutGlobalScopes()->where('branch_id', $this->branch->id)->where('payment_status', 'paid')->firstOrFail();
        $this->get("/nota/{$paid->public_tracking_token}")->assertOk()->assertDontSee('Bayar Non-Tunai');
    }

    public function test_partial_update_keeps_payment_info_and_qris_can_be_replaced_or_removed(): void
    {
        $this->updateBranch(['bank_account_number' => '987654', 'qris_image' => $this->pngDataUrl()])->assertOk();
        $oldPath = $this->branch->fresh()->qris_static_path;

        // Toggle aktif (tanpa field rekening/QRIS) tidak boleh menghapus data pembayaran.
        $this->updateBranch(['is_active' => true])->assertOk();
        $this->assertSame('987654', $this->branch->fresh()->bank_account_number);
        $this->assertSame($oldPath, $this->branch->fresh()->qris_static_path);

        $this->updateBranch(['qris_image' => $this->pngDataUrl()])->assertOk();
        $newPath = $this->branch->fresh()->qris_static_path;
        $this->assertNotSame($oldPath, $newPath);
        Storage::assertMissing($oldPath);

        $this->updateBranch(['remove_qris' => true, 'bank_account_number' => ''])->assertOk()->assertJsonPath('branch.qris_url', null);
        Storage::assertMissing($newPath);
        $this->assertNull($this->branch->fresh()->bank_account_number);
    }

    public function test_non_image_upload_is_rejected(): void
    {
        $this->updateBranch(['qris_image' => 'data:image/png;base64,'.base64_encode('<?php echo 1;')])->assertStatus(422);
        $this->assertNull($this->branch->fresh()->qris_static_path);
    }
}
