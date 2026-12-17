<?php

use App\Modules\Core\Livewire\Settings\Numbering;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\People\Models\Customer;
use App\Modules\Sales\Livewire\Orders\Form as OrderForm;
use App\Support\Database\Atomic;
use App\Support\Documents\DocumentException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Livewire;
use Tests\Fixtures\TestDocument;

/*
 * Never COUNT + 1: numbers come from DocumentNumber (highest + 1, under a lock,
 * assigned on save). These tests pin the cases that produce "Duplicate entry"
 * errors in systems that count rows or trust the form.
 */

beforeEach(fn () => seedBase());

function dbError(int $code, string $state = '23000'): QueryException
{
    $pdo = new PDOException("SQLSTATE[{$state}]: error {$code}");
    $pdo->errorInfo = [$state, $code, "error {$code}"];

    return $code === 1062
        ? new UniqueConstraintViolationException('mysql', 'insert into x', [], $pdo)
        : new QueryException('mysql', 'insert into x', [], $pdo);
}

/** Calls $save and returns what it threw (null if nothing), so the caller's counter is not hidden in an arrow fn. */
function thrown(Closure $save): ?Throwable
{
    try {
        $save();
    } catch (Throwable $e) {
        return $e;
    }

    return null;
}

/** Runs $test outside RefreshDatabase's transaction, as a real request does. */
function outsideTransaction(Closure $test): void
{
    DB::rollBack();
    try {
        $test();
    } finally {
        DB::beginTransaction();
    }
}

it('gives a new number after a record is deleted, never the deleted one or a repeat', function () {
    $first = Customer::factory()->create();
    $second = Customer::factory()->create();
    expect([$first->code, $second->code])->toBe(['CUS-0001', 'CUS-0002']);

    $first->forceDelete();

    expect(Customer::factory()->create()->code)->toBe('CUS-0003');
});

it('continues after codes typed by hand or imported, so the next automatic code is free', function () {
    Customer::factory()->create();                       // CUS-0001
    Customer::factory()->create(['code' => 'CUS-0150']); // imported from the old system

    expect(Customer::factory()->create()->code)->toBe('CUS-0151');
});

it('ignores codes typed in another shape when finding the highest number', function () {
    Customer::factory()->create(['code' => 'CUS-9']);       // too few digits
    Customer::factory()->create(['code' => 'CUS-09999']);   // a leading zero past the padding
    Customer::factory()->create(['code' => 'CUS-77-X']);
    Customer::factory()->create(['code' => 'VIP-0500']);    // another series

    expect(Customer::factory()->create()->code)->toBe('CUS-0001');
});

it('never goes back below a used number when "next number" is set too low in Settings', function () {
    Customer::factory()->count(3)->create(); // CUS-0001 … CUS-0003
    $this->actingAs(admin());

    Livewire::test(Numbering::class)->call('edit', 'customer')->set('next_number', 1)->call('save')->assertHasNoErrors();

    expect(app(DocumentNumber::class)->preview('customer'))->toBe('CUS-0004')
        ->and(Customer::factory()->create()->code)->toBe('CUS-0004');
    Livewire::test(Numbering::class)->call('edit', 'customer')->assertSet('next_number', 5); // CUS-0004 is used now
});

it('counts soft-deleted records, so a deleted number is never handed out again', function () {
    Customer::factory()->create(['code' => 'CUS-0040'])->delete();

    expect(Customer::factory()->create()->code)->toBe('CUS-0041');
});

it('does not let the browser send a number: create forms have no number field to post', function () {
    $this->actingAs(admin());

    Livewire::test(OrderForm::class)->set('number', 'SO-26-0001');
})->throws(PublicPropertyNotFoundException::class);

it('never changes a saved document number', function () {
    $doc = TestDocument::query()->create(['number' => 'TD-26-0001', 'document_date' => '2026-11-05']);

    $doc->number = 'TD-26-0002';
    $doc->save();
})->throws(DocumentException::class, 'a document number cannot be changed');

it('takes the next bank account code under a lock, after the highest one in the exact format', function () {
    $banks = GlAccount::system('banks');
    GlAccount::query()->create(['code' => $banks->code.'-07', 'name' => 'Old bank', 'type' => 'asset', 'parent_id' => $banks->id]);
    GlAccount::query()->create(['code' => $banks->code.'-OLD', 'name' => 'Typed by hand', 'type' => 'asset', 'parent_id' => $banks->id]);

    $account = app(MoneyAccounts::class)->create(['name' => 'New bank', 'type' => MoneyAccount::BANK, 'currency_code' => 'PKR']);

    expect($account->glAccount->code)->toBe($banks->code.'-08');
});

describe('Atomic::save', function () {
    it('runs the whole save again on a duplicate key and stops after 3 attempts', function () {
        outsideTransaction(function () {
            $attempts = 0;
            $e = thrown(function () use (&$attempts) {
                Atomic::save(function () use (&$attempts) {
                    $attempts++;
                    throw dbError(1062);
                });
            });

            expect($e)->toBeInstanceOf(DocumentException::class)
                ->and($e->getMessage())->toContain('already used')
                ->and($attempts)->toBe(3);
        });
    });

    it('succeeds when a retry gets a fresh number', function () {
        outsideTransaction(function () {
            $attempts = 0;
            $result = Atomic::save(function () use (&$attempts) {
                if (++$attempts < 3) {
                    throw dbError(1062);
                }

                return 'saved';
            });

            expect($result)->toBe('saved')->and($attempts)->toBe(3);
        });
    });

    it('retries a deadlock with a plain message at the end', function () {
        outsideTransaction(function () {
            $attempts = 0;
            $e = thrown(function () use (&$attempts) {
                Atomic::save(function () use (&$attempts) {
                    $attempts++;
                    throw dbError(1213, '40001');
                });
            });

            expect($e)->toBeInstanceOf(DocumentException::class)
                ->and($e->getMessage())->toContain('Another user was saving')
                ->and($attempts)->toBe(3);
        });
    });

    it('does not retry or hide any other error', function () {
        outsideTransaction(function () {
            $attempts = 0;
            $e = thrown(function () use (&$attempts) {
                Atomic::save(function () use (&$attempts) {
                    $attempts++;
                    throw dbError(1452);
                });
            });
            expect($e)->toBeInstanceOf(QueryException::class)->and($attempts)->toBe(1);

            $e = thrown(fn () => Atomic::save(fn () => throw new RuntimeException('a real bug')));
            expect($e)->toBeInstanceOf(RuntimeException::class)->and($e->getMessage())->toBe('a real bug');
        });
    });

    it('does not retry an edit of an existing record, nor inside a caller\'s transaction', function () {
        outsideTransaction(function () {
            $attempts = 0;
            $e = thrown(function () use (&$attempts) {
                Atomic::save(function () use (&$attempts) {
                    $attempts++;
                    throw dbError(1062);
                }, retry: false);
            });
            expect($e)->toBeInstanceOf(UniqueConstraintViolationException::class)->and($attempts)->toBe(1);
        });

        $attempts = 0; // RefreshDatabase's transaction is the caller's here
        $e = thrown(function () use (&$attempts) {
            Atomic::save(function () use (&$attempts) {
                $attempts++;
                throw dbError(1062);
            });
        });
        expect($e)->toBeInstanceOf(UniqueConstraintViolationException::class)->and($attempts)->toBe(1);
    });
});
