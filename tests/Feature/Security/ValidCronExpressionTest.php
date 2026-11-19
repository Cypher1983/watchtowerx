<?php

declare(strict_types=1);

use App\Rules\ValidCronExpression;
use Illuminate\Support\Facades\Validator;

function cronPasses(mixed $value): bool
{
    return Validator::make(['cron' => $value], ['cron' => [new ValidCronExpression]])->passes();
}

it('accepts cron expressions the scheduler understands', function (string $cron) {
    expect(cronPasses($cron))->toBeTrue();
})->with(['*/5 * * * *', '15 * * * *', '0 2 * * 0', '@daily']);

it('rejects anything else', function (mixed $cron) {
    expect(cronPasses($cron))->toBeFalse();
})->with([
    'too few fields' => '* * *',
    'out of range' => '61 * * * *',
    'shell' => '* * * * *; touch pwned',
    'words' => 'every five minutes',
    'not a string' => [['* * * * *']],
]);
