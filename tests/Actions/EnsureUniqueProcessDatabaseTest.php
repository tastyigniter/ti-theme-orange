<?php

declare(strict_types=1);

namespace Igniter\Orange\Tests\Actions;

use Exception;
use Igniter\Orange\Actions\EnsureUniqueProcess;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function lockIsFree(string $lockKey): bool
{
    return DB::selectOne('SELECT IS_FREE_LOCK(?) as is_free', [$lockKey])->is_free === 1;
}

it('leaves no lock behind when every attempt fails with a query error', function(): void {
    $lockKey = 'orange-test-'.uniqid();
    $runs = 0;

    $saveOrder = function() use (&$runs): void {
        $runs++;
        DB::select('SELECT * FROM a_table_that_does_not_exist');
    };

    expect(fn(): mixed => (new EnsureUniqueProcess)->maxRetries(2)->retryDelay(0)->attemptWithLock($lockKey, $saveOrder))
        ->toThrow(QueryException::class)
        ->and($runs)->toBe(2)
        ->and(lockIsFree($lockKey))->toBeTrue();
});

it('leaves no lock behind when a deadlock is reported on the last attempt', function(): void {
    $lockKey = 'orange-test-'.uniqid();

    expect(fn(): mixed => (new EnsureUniqueProcess)->maxRetries(2)->retryDelay(0)->attemptWithLock(
        $lockKey,
        fn(): never => throw new QueryException('mysql', 'UPDATE', [], new Exception('Deadlock', 1213)),
    ))->toThrow(QueryException::class)
        ->and(lockIsFree($lockKey))->toBeTrue();
});

it('holds the lock while the callback runs and frees it afterwards', function(): void {
    $lockKey = 'orange-test-'.uniqid();

    $freeDuringCallback = (new EnsureUniqueProcess)->attemptWithLock($lockKey, fn(): bool => lockIsFree($lockKey));

    expect($freeDuringCallback)->toBeFalse()->and(lockIsFree($lockKey))->toBeTrue();
});
