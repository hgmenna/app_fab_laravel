<?php

use App\Services\TeamFivePinsRules;
use Illuminate\Validation\ValidationException;

function teamRubbers(int $target = 100): array
{
    return ['single_1' => [$target, 80], 'single_2' => [$target, 90], 'double' => [60, $target], 'relay' => [$target === 100 ? 160 : 200, 120]];
}

function teamCycle(array $points = [[400,300], [400,300], [400,300]]): array
{
    return collect([[1,2], [2,3], [3,1]])->map(fn ($teams, $i) => ['teams' => $teams,
        'result' => ['complete' => true, 'winner' => 0, 'sets' => [3,2], 'points' => $points[$i]]])->all();
}

it('counts relay twice and requires four games in groups even at three nil', function () {
    $rules = new TeamFivePinsRules; $result = $rules->result(teamRubbers(), false);
    expect($result['sets'])->toBe([4,1])->and($result['winner'])->toBe(0)->and($result['complete'])->toBeTrue();
    expect($rules->result(['single_1' => [100,0], 'single_2' => [100,0], 'double' => [100,0]], false)['complete'])->toBeFalse();
});

it('awards five encounter points between both teams with no separate victory bonus', function () {
    $rules = new TeamFivePinsRules;
    $scores = teamRubbers();
    $scores['relay'] = [120, 160];
    $result = $rules->result($scores, false);
    expect($result['sets'])->toBe([2, 3])->and($result['winner'])->toBe(1);
    $rows = $rules->standings([1, 2], [['teams' => [1, 2], 'result' => $result]])['rows'];
    expect($rows[0]['id'])->toBe(2)->and($rows[0]['match_points'])->toBe(3)->and($rows[0]['won'])->toBe(1)
        ->and($rows[1]['match_points'])->toBe(2)->and(array_sum(array_column($rows, 'match_points')))->toBe(5);
    $result = $rules->result(teamRubbers(), false);
    $rows = $rules->standings([1, 2], [['teams' => [1, 2], 'result' => $result]])['rows'];
    expect($rows[0]['match_points'])->toBe(4)->and($rows[0]['match_points_against'])->toBe(1)
        ->and($rows[1]['match_points'])->toBe(1)->and($rows[1]['match_points_against'])->toBe(4);
});

it('ends knockout at three nil and forbids its relay', function () {
    $rules = new TeamFivePinsRules; $scores = ['single_1' => [120,0], 'single_2' => [120,0], 'double' => [120,0]];
    expect($rules->result($scores, true)['complete'])->toBeTrue();
    expect(fn () => $rules->result($scores + ['relay' => [200,50]], true))->toThrow(ValidationException::class);
});

it('requires a relay to 200 when knockout starts two one', function () {
    $scores = teamRubbers(120); $scores['relay'] = [150,200];
    $result = (new TeamFivePinsRules)->result($scores, true);
    expect($result['sets'])->toBe([2,3])->and($result['winner'])->toBe(1);
    $scores['relay'] = [150,160];
    expect(fn () => (new TeamFivePinsRules)->result($scores, true))->toThrow(ValidationException::class);
});

it('uses direct encounter before set totals for a two team tie', function () {
    $matches = [];
    foreach ([[1,2,3,2], [1,3,3,2], [4,1,5,0], [2,3,5,0], [2,4,5,0], [3,4,3,2]] as [$a,$b,$sa,$sb]) {
        $matches[] = ['teams' => [$a,$b], 'result' => ['complete' => true, 'winner' => 0, 'sets' => [$sa,$sb], 'points' => [400,300]]];
    }
    expect(array_column((new TeamFivePinsRules)->standings([1,2,3,4], $matches)['rows'], 'id'))->toBe([1,2,3,4]);
});

it('uses average for third and direct encounter for the remaining first two in a triple tie', function () {
    $ranking = (new TeamFivePinsRules)->standings([1,2,3], teamCycle([[400,300], [400,300], [500,200]]));
    expect(array_column($ranking['rows'], 'id'))->toBe([2,3,1])->and($ranking['resolved'])->toBeTrue();
});

it('requires penalty shots and sudden death for a completely equal triple tie', function () {
    $rules = new TeamFivePinsRules;
    expect($rules->standings([1,2,3], teamCycle())['resolved'])->toBeFalse();
    $shots = [1 => [1,1,1,1], 2 => [2,2,2,2], 3 => [2,2,2,2]];
    expect($rules->standings([1,2,3], teamCycle(), $shots)['resolved'])->toBeFalse();
    $shots[2][] = 2; $shots[3][] = 4;
    $ranking = $rules->standings([1,2,3], teamCycle(), $shots);
    expect(array_column($ranking['rows'], 'id'))->toBe([3,2,1])->and($ranking['resolved'])->toBeTrue();
});

it('uses the eight team bracket drawn in the supplied regulations', function () {
    expect((new TeamFivePinsRules)->seedOrder(8))->toBe([1,8,5,4,3,6,7,2]);
});
