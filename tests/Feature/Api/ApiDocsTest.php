<?php

use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('only platform admins can open the API documentation and its OpenAPI file', function () {
    $this->get('/docs/api')->assertRedirect(route('login'));
    $this->get('/docs/api.json')->assertRedirect(route('login'));

    $chair = User::factory()->create();
    createGroupFor($chair);
    $this->actingAs($chair)->get('/docs/api')->assertForbidden();
    $this->get('/docs/api.json')->assertForbidden();

    $this->actingAs(User::factory()->platformAdmin()->create())->get('/docs/api')->assertOk();
});

test('the documentation describes the mobile endpoints and how to sign in', function () {
    $document = $this->actingAs(User::factory()->platformAdmin()->create())->getJson('/docs/api.json')->assertOk()->json();

    expect($document['info']['title'])->toBe('KIBUBU mobile API')
        ->and($document['info']['description'])->toContain('Authorization: Bearer')
        ->and($document['paths'])->toHaveKeys(['/v1/auth/login', '/v1/groups/{group}/me/summary', '/v1/groups/{group}/me/statement.pdf', '/v1/notifications'])
        ->and($document['components']['securitySchemes'])->toHaveKey('http')
        ->and($document['paths']['/v1/auth/login']['post']['security'])->toBe([])
        ->and(array_keys($document['paths']))->each->toStartWith('/v1/');
});
