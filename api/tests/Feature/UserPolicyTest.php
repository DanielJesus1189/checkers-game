<?php

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('grants the user policy permissions only to the intended roles and owner', function () {
    $policy = new UserPolicy;
    $player = User::factory()->create();
    $otherPlayer = User::factory()->create();
    $admin = User::factory()->admin()->create();

    expect([
        'player viewAny' => $policy->viewAny($player),
        'admin viewAny' => $policy->viewAny($admin),
        'player create' => $policy->create($player),
        'admin create' => $policy->create($admin),
        'player views self' => $policy->view($player, $player),
        'player views another player' => $policy->view($player, $otherPlayer),
        'admin views another player' => $policy->view($admin, $otherPlayer),
        'player updates self' => $policy->update($player, $player),
        'player updates another player' => $policy->update($player, $otherPlayer),
        'admin updates another player' => $policy->update($admin, $otherPlayer),
        'player deletes another player' => $policy->delete($player, $otherPlayer),
        'admin deletes another player' => $policy->delete($admin, $otherPlayer),
    ])->toBe([
        'player viewAny' => false,
        'admin viewAny' => true,
        'player create' => false,
        'admin create' => true,
        'player views self' => true,
        'player views another player' => false,
        'admin views another player' => true,
        'player updates self' => true,
        'player updates another player' => false,
        'admin updates another player' => true,
        'player deletes another player' => false,
        'admin deletes another player' => true,
    ]);
});
