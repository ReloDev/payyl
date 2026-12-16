<?php

namespace Tests\Feature;

use App\Models\FedapayCustomer;
use App\Models\Plateform;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_has_exact_tables_from_specification(): void
    {
        $tables = collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn (string $name) => str_starts_with($name, 'sqlite_'))
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            'failed_jobs',
            'fedapay_customers',
            'migrations',
            'password_resets',
            'plateforms',
            'transactions',
            'users',
        ], $tables);
    }

    public function test_tables_have_exact_columns_in_order_and_nullability(): void
    {
        $expected = [
            'failed_jobs' => [
                ['name' => 'id', 'nullable' => false],
                ['name' => 'uuid', 'nullable' => false],
                ['name' => 'connection', 'nullable' => false],
                ['name' => 'queue', 'nullable' => false],
                ['name' => 'payload', 'nullable' => false],
                ['name' => 'exception', 'nullable' => false],
                ['name' => 'failed_at', 'nullable' => false],
            ],
            'fedapay_customers' => [
                ['name' => 'id', 'nullable' => false],
                ['name' => 'firstname', 'nullable' => false],
                ['name' => 'lastname', 'nullable' => false],
                ['name' => 'email', 'nullable' => false],
                ['name' => 'number', 'nullable' => false],
                ['name' => 'country', 'nullable' => false],
                ['name' => 'created_at', 'nullable' => true],
                ['name' => 'updated_at', 'nullable' => true],
                ['name' => 'feda_id', 'nullable' => true],
            ],
            'password_resets' => [
                ['name' => 'email', 'nullable' => false],
                ['name' => 'token', 'nullable' => false],
                ['name' => 'created_at', 'nullable' => true],
            ],
            'plateforms' => [
                ['name' => 'id', 'nullable' => false],
                ['name' => 'origin', 'nullable' => false],
                ['name' => 'name', 'nullable' => false],
                ['name' => 'api_token', 'nullable' => true],
                ['name' => 'token_created_at', 'nullable' => true],
                ['name' => 'created_at', 'nullable' => true],
                ['name' => 'updated_at', 'nullable' => true],
            ],
            'transactions' => [
                ['name' => 'id', 'nullable' => false],
                ['name' => 'reference', 'nullable' => true],
                ['name' => 'initial_reference', 'nullable' => true],
                ['name' => 'feda_initial_transaction_id', 'nullable' => true],
                ['name' => 'feda_payment_mode', 'nullable' => true],
                ['name' => 'feda_currency_json', 'nullable' => true],
                ['name' => 'feda_transaction_id', 'nullable' => true],
                ['name' => 'feda_customer_id', 'nullable' => true],
                ['name' => 'service', 'nullable' => false],
                ['name' => 'origin', 'nullable' => false],
                ['name' => 'type', 'nullable' => false],
                ['name' => 'status', 'nullable' => false],
                ['name' => 'phone_number', 'nullable' => false],
                ['name' => 'callback_url', 'nullable' => true],
                ['name' => 'amount', 'nullable' => true],
                ['name' => 'comment', 'nullable' => true],
                ['name' => 'customer_email', 'nullable' => true],
                ['name' => 'request', 'nullable' => false],
                ['name' => 'response', 'nullable' => true],
                ['name' => 'created_at', 'nullable' => true],
                ['name' => 'updated_at', 'nullable' => true],
            ],
            'users' => [
                ['name' => 'id', 'nullable' => false],
                ['name' => 'name', 'nullable' => false],
                ['name' => 'email', 'nullable' => false],
                ['name' => 'email_verified_at', 'nullable' => true],
                ['name' => 'password', 'nullable' => false],
                ['name' => 'remember_token', 'nullable' => true],
                ['name' => 'created_at', 'nullable' => true],
                ['name' => 'updated_at', 'nullable' => true],
            ],
        ];

        foreach ($expected as $table => $expectedColumns) {
            $actualColumns = collect(Schema::getColumns($table))
                ->map(fn (array $col) => [
                    'name' => $col['name'],
                    'nullable' => $col['nullable'],
                ])
                ->values()
                ->all();

            $this->assertSame($expectedColumns, $actualColumns, "Column mismatch on table {$table}");
        }
    }

    public function test_tables_have_expected_unique_and_index_constraints(): void
    {
        $plateformIndexes = collect(Schema::getIndexes('plateforms'));
        $this->assertTrue($plateformIndexes->contains(fn ($idx) => $idx['columns'] === ['origin'] && $idx['unique']));
        $this->assertTrue($plateformIndexes->contains(fn ($idx) => $idx['columns'] === ['api_token'] && $idx['unique']));

        $failedJobsIndexes = collect(Schema::getIndexes('failed_jobs'));
        $this->assertTrue($failedJobsIndexes->contains(fn ($idx) => $idx['columns'] === ['uuid'] && $idx['unique']));

        $passwordResetsIndexes = collect(Schema::getIndexes('password_resets'));
        $this->assertTrue($passwordResetsIndexes->contains(fn ($idx) => $idx['columns'] === ['email']));

        $usersIndexes = collect(Schema::getIndexes('users'));
        $this->assertTrue($usersIndexes->contains(fn ($idx) => $idx['columns'] === ['email'] && $idx['unique']));
    }

    public function test_models_have_exact_fillable_attributes(): void
    {
        $this->assertSame([
            'origin',
            'request',
            'response',
            'service',
            'type',
            'status',
            'amount',
            'comment',
            'customer_email',
            'phone_number',
            'reference',
            'initial_reference',
            'callback_url',
            'feda_customer_id',
            'feda_initial_transaction_id',
            'feda_transaction_id',
            'feda_currency_json',
            'feda_payment_mode',
        ], (new Transaction())->getFillable());

        $this->assertSame([
            'origin',
            'name',
            'api_token',
            'token_created_at',
        ], (new Plateform())->getFillable());

        $this->assertSame([
            'firstname',
            'lastname',
            'email',
            'number',
            'country',
            'feda_id',
        ], (new FedapayCustomer())->getFillable());

        $this->assertSame([
            'name',
            'email',
            'password',
        ], (new User())->getFillable());
    }
}
