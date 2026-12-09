<?php

use App\Services\CompetitionTableAvailability;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

it('uses configured capacity independently of tablet count and excludes occupied tables', function () {
    $marker = ['linked' => [1, 2, 4, 8], 'available' => [1, 4, 8], 'unlinked' => [3]];
    expect(CompetitionTableAvailability::options(6, [3], $marker))->toBe([1 => 'Mesa 1', 4 => 'Mesa 4', 5 => 'Mesa 5', 6 => 'Mesa 6'])
        ->and(CompetitionTableAvailability::options(2, [], $marker))->toBe([1 => 'Mesa 1'])
        ->and(CompetitionTableAvailability::options(0, [], $marker))->toBe([])
        ->and(CompetitionTableAvailability::options(3, [], ['linked' => [], 'available' => []]))->toHaveCount(3)
        ->and(CompetitionTableAvailability::hasTablet(1, $marker))->toBeTrue()
        ->and(CompetitionTableAvailability::hasTablet(5, $marker))->toBeFalse();
});

it('rejects a remote table outside the configured range and a newly occupied tablet', function () {
    $marker = ['linked' => [1, 2, 4], 'available' => [1, 4]];
    expect(fn () => CompetitionTableAvailability::assertUsable(3, 4, $marker))->toThrow(ValidationException::class)
        ->and(fn () => CompetitionTableAvailability::assertUsable(3, 2, $marker))->toThrow(ValidationException::class);
    CompetitionTableAvailability::assertUsable(3, 3, $marker);
});
