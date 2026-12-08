<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as AuthUser;

it('preserves exact permission names and denial in reusable resource policies', function () {
    $operations = ['viewAny' => 'ViewAny', 'view' => 'View', 'create' => 'Create', 'update' => 'Update', 'delete' => 'Delete', 'restore' => 'Restore', 'forceDelete' => 'ForceDelete', 'forceDeleteAny' => 'ForceDeleteAny', 'restoreAny' => 'RestoreAny', 'replicate' => 'Replicate', 'reorder' => 'Reorder'];
    foreach (['City', 'Club', 'Country', 'Federation', 'Role', 'State', 'TournamentInstance'] as $resource) {
        $class = 'App\\Policies\\'.$resource.'Policy';
        $policy = new $class;
        foreach ($operations as $method => $ability) {
            foreach ([true, false] as $allowed) {
                $user = Mockery::mock(AuthUser::class);
                $user->shouldReceive('can')->once()->with($ability.':'.$resource)->andReturn($allowed);
                expect($policy->$method($user, new class extends Model {}))->toBe($allowed);
            }
        }
    }
});
