<?php

use App\Rules\WorkerName;

/**
 * Whether the rule accepts the value.
 */
function workerNamePasses(mixed $value): bool
{
    $passes = true;

    (new WorkerName)->validate('worker_name', $value, function () use (&$passes): void {
        $passes = false;
    });

    return $passes;
}

it('accepts letters, numbers, dots, dashes, and underscores', function (string $name) {
    expect(workerNamePasses($name))->toBeTrue();
})->with([
    'account and worker' => 'account.rig01',
    'underscore' => 'account_rig-01',
    'single character' => 'a',
]);

it('rejects other characters or a leading separator', function (mixed $name) {
    expect(workerNamePasses($name))->toBeFalse();
})->with([
    'space' => 'account rig01',
    'colon' => 'account:password',
    'at sign' => 'account@pool',
    'leading dot' => '.rig01',
    'trailing newline' => "account.rig01\n",
    'not text' => [['account.rig01']],
]);
