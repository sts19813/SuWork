<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\IntegrationClient;
use App\Models\Property;
use App\Models\PropertyType;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AirbnbExpenseApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_expense_api_requires_an_airbnb_token(): void
    {
        $key = (string) Str::uuid();

        $this->getJson('/api/internal/airbnb/expenses/'.$key)->assertUnauthorized();
        $this->withToken($this->token(['other']))->postJson('/api/internal/airbnb/expenses/'.$key, [])->assertForbidden();

        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_upload_is_idempotent_and_does_not_create_income_or_change_existing_expenses(): void
    {
        Storage::fake('public');
        $property = $this->property();
        $existing = Expense::query()->create(['property_id' => $property->id, 'concept' => 'Gasto anterior', 'amount' => '90.00', 'due_date' => '2026-01-01']);
        $original = $existing->fresh()->getRawOriginal();
        $key = (string) Str::uuid();
        $payload = $this->payload($property) + ['files' => [UploadedFile::fake()->create('factura.pdf', 8, 'application/pdf')], 'file_keys' => [(string) Str::uuid()]];
        $this->withToken($this->token());

        $response = $this->post('/api/internal/airbnb/expenses/'.$key, $payload)->assertCreated()->assertJsonPath('data.revision', 0);
        $this->post('/api/internal/airbnb/expenses/'.$key, $payload)->assertOk()->assertJsonPath('data.expense_uuid', $response->json('data.expense_uuid'));

        $this->assertDatabaseCount('expenses', 2);
        $this->assertDatabaseCount('expense_files', 1);
        $this->assertDatabaseCount('airbnb_expense_links', 1);
        $this->assertDatabaseCount('charges', 0);
        $this->assertDatabaseCount('charge_payments', 0);
        $this->assertSame($original, $existing->fresh()->getRawOriginal());
        $expense = Expense::query()->where('uuid', $response->json('data.expense_uuid'))->firstOrFail();
        $this->assertNull($expense->paid_at);
        $this->assertNull($expense->created_by);
        $this->assertStringContainsString('Antonello (Anfitrión)', $expense->description);
        Storage::disk('public')->assertExists($expense->files()->firstOrFail()->path);
    }

    public function test_edit_updates_the_same_expense_preserves_native_attachments_and_rejects_stale_versions(): void
    {
        Storage::fake('public');
        $property = $this->property();
        $key = (string) Str::uuid();
        $payload = $this->payload($property);
        $this->withToken($this->token());
        $first = $this->postJson('/api/internal/airbnb/expenses/'.$key, $payload)->assertCreated();
        $expense = Expense::query()->where('uuid', $first->json('data.expense_uuid'))->firstOrFail();
        $native = $expense->files()->create(['path' => 'native.pdf', 'type' => 'pdf', 'mime_type' => 'application/pdf', 'original_name' => 'Archivo de SuHomes.pdf', 'size' => 8]);
        $expense->update(['paid_at' => '2026-12-10 10:00:00']);

        $this->postJson('/api/internal/airbnb/expenses/'.$key, array_replace($payload, ['revision' => 1, 'amount' => '700.00', 'recorded_by_name' => 'Otro nombre']))
            ->assertOk()->assertJsonPath('data.expense_uuid', $first->json('data.expense_uuid'))->assertJsonPath('data.origin.name', 'Antonello');
        $this->postJson('/api/internal/airbnb/expenses/'.$key, $payload)->assertConflict();

        $this->assertDatabaseCount('expenses', 1);
        $this->assertSame('700.00', $expense->fresh()->amount);
        $this->assertSame('2026-12-10 10:00:00', $expense->fresh()->paid_at->format('Y-m-d H:i:s'));
        $this->assertModelExists($native);
        $this->getJson('/api/internal/airbnb/expenses/'.$key)->assertOk()->assertJsonPath('data.revision', 1);
    }

    public function test_unlinked_property_and_invalid_files_do_not_create_expenses(): void
    {
        Storage::fake('public');
        $property = $this->property();
        $property->update(['airbnb_managed_at' => null]);
        $this->withToken($this->token());

        $this->postJson('/api/internal/airbnb/expenses/'.Str::uuid(), $this->payload($property))->assertUnprocessable();
        $this->post('/api/internal/airbnb/expenses/'.Str::uuid(), $this->payload($property) + ['files' => [UploadedFile::fake()->create('script.html', 1, 'text/html')], 'file_keys' => [(string) Str::uuid()]])->assertSessionHasErrors('files.0');

        $this->assertDatabaseCount('expenses', 0);
        Storage::disk('public')->assertDirectoryEmpty('/');
    }

    /** @param list<string> $abilities */
    private function token(array $abilities = ['airbnb']): string
    {
        return IntegrationClient::query()->create(['name' => 'Reservas test', 'key' => 'test-'.Str::uuid()])->createToken('test', $abilities)->plainTextToken;
    }

    private function property(): Property
    {
        $type = PropertyType::query()->create(['name' => 'Casa', 'slug' => 'casa', 'is_active' => true]);
        $zone = Zone::query()->create(['name' => 'Centro', 'slug' => 'centro', 'is_active' => true]);

        return Property::query()->create(['internal_name' => 'Propiedad de prueba', 'property_type_id' => $type->id, 'zone_id' => $zone->id, 'full_address' => 'Dirección de prueba', 'status' => Property::STATUS_BLOCKED, 'onboarding_step' => 5, 'airbnb_enabled_at' => now(), 'airbnb_managed_at' => now(), 'airbnb_external_property_id' => 'property-test']);
    }

    /** @return array<string, mixed> */
    private function payload(Property $property): array
    {
        return ['property_uuid' => $property->uuid, 'revision' => 0, 'concept' => 'Gasto de prueba', 'amount' => '500.00', 'currency' => 'MXN', 'expense_date' => '2026-12-10', 'recorded_by_name' => 'Antonello', 'recorded_by_role' => 'Anfitrión', 'recorded_at' => '2026-12-10T12:00:00Z'];
    }
}
