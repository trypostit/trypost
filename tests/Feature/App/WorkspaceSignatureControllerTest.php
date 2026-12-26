<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSignature;

beforeEach(function (): void {
    $this->user = User::factory()->create([]);
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('member'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
});

// Index tests
test('signatures index requires authentication', function (): void {
    $response = $this->get(route('app.signatures.index'));

    $response->assertRedirect(route('login'));
});

test('signatures index shows signatures for workspace', function (): void {
    WorkspaceSignature::factory()->count(3)->create(['workspace_id' => $this->workspace->id]);

    $response = $this->actingAs($this->user)->get(route('app.signatures.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('app/signatures/Index', false)
        ->has('workspace')
        ->has('signatures.data', 3)
    );
});

test('signatures index redirects if no workspace', function (): void {
    $this->user->update(['current_workspace_id' => null]);

    $response = $this->actingAs($this->user)->get(route('app.signatures.index'));

    $response->assertRedirect(route('app.workspaces.create'));
});

// Store tests
test('store signature requires authentication', function (): void {
    $response = $this->post(route('app.signatures.store'), [
        'name' => 'Marketing',
        'content' => '#marketing #digital #growth',
    ]);

    $response->assertRedirect(route('login'));
});

test('store signature creates signature', function (): void {
    $response = $this->actingAs($this->user)->from(route('app.signatures.index', ['search' => 'Mar']))->post(route('app.signatures.store'), [
        'name' => 'Marketing',
        'content' => '#marketing #digital #growth',
    ]);

    $response->assertRedirect(route('app.signatures.index', ['search' => 'Mar']))
        ->assertSessionMissing('flash.banner');

    $this->assertDatabaseHas('workspace_signatures', [
        'workspace_id' => $this->workspace->id,
        'name' => 'Marketing',
        'content' => '#marketing #digital #growth',
    ]);
});

test('composer creates signature with JSON without leaving the post', function (): void {
    $this->actingAs($this->user)
        ->postJson(route('app.signatures.store'), [
            'name' => 'Launch',
            'content' => '#launch',
        ])
        ->assertCreated()
        ->assertJsonPath('name', 'Launch')
        ->assertJsonPath('content', '#launch')
        ->assertJsonStructure(['id']);

    $this->assertDatabaseHas('workspace_signatures', [
        'workspace_id' => $this->workspace->id,
        'name' => 'Launch',
    ]);
});

test('composer gets JSON validation errors for invalid signature', function (): void {
    $this->actingAs($this->user)
        ->postJson(route('app.signatures.store'), ['name' => '', 'content' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'content']);
});

test('store signature validates required fields', function (): void {
    $response = $this->actingAs($this->user)->post(route('app.signatures.store'), [
        'name' => '',
        'content' => '',
    ]);

    $response->assertSessionHasErrors(['name', 'content']);
});

// Update tests
test('update signature requires authentication', function (): void {
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $response = $this->put(route('app.signatures.update', $signature), [
        'name' => 'Updated Name',
        'content' => '#updated #content',
    ]);

    $response->assertRedirect(route('login'));
});

test('update signature updates the signature', function (): void {
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $response = $this->actingAs($this->user)->from(route('app.signatures.index', ['search' => 'Upd']))->put(route('app.signatures.update', $signature), [
        'name' => 'Updated Name',
        'content' => '#updated #content',
    ]);

    $response->assertRedirect(route('app.signatures.index', ['search' => 'Upd']))
        ->assertSessionMissing('flash.banner');

    $signature->refresh();
    expect($signature->name)->toBe('Updated Name');
    expect($signature->content)->toBe('#updated #content');
});

test('composer updates signature with JSON and keeps workspace isolation', function (): void {
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)
        ->putJson(route('app.signatures.update', $signature), [
            'name' => 'Updated in composer',
            'content' => '#updated',
        ])
        ->assertOk()
        ->assertJsonPath('id', $signature->id)
        ->assertJsonPath('content', '#updated');

    expect($signature->fresh()->name)->toBe('Updated in composer');

    $otherWorkspace = Workspace::factory()->create();
    $otherSignature = WorkspaceSignature::factory()->create(['workspace_id' => $otherWorkspace->id]);

    $this->actingAs($this->user)
        ->putJson(route('app.signatures.update', $otherSignature), [
            'name' => 'Not allowed',
            'content' => '#no',
        ])
        ->assertNotFound();
});

test('update signature returns 404 for other workspace signature', function (): void {
    $otherWorkspace = Workspace::factory()->create();
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $otherWorkspace->id]);

    $response = $this->actingAs($this->user)->put(route('app.signatures.update', $signature), [
        'name' => 'Updated Name',
        'content' => '#updated #content',
    ]);

    $response->assertNotFound();
});

// Destroy tests
test('destroy signature requires authentication', function (): void {
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $response = $this->delete(route('app.signatures.destroy', $signature));

    $response->assertRedirect(route('login'));
});

test('destroy signature deletes the signature', function (): void {
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $response = $this->actingAs($this->user)->from(route('app.signatures.index', ['search' => 'Del']))->delete(route('app.signatures.destroy', $signature));

    $response->assertRedirect(route('app.signatures.index', ['search' => 'Del']))
        ->assertSessionMissing('flash.banner');
    expect(WorkspaceSignature::find($signature->id))->toBeNull();
});

test('destroy signature returns 404 for other workspace signature', function (): void {
    $otherWorkspace = Workspace::factory()->create();
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $otherWorkspace->id]);

    $response = $this->actingAs($this->user)->delete(route('app.signatures.destroy', $signature));

    $response->assertNotFound();
});

test('signatures index filters by search query', function (): void {
    WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Marketing']);
    WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Travel']);
    WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Food']);

    $response = $this->actingAs($this->user)->get(route('app.signatures.index', ['search' => 'market']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('signatures.data', 1)
        ->has('filters')
        ->where('filters.search', 'market')
    );
});

test('signatures index search is case insensitive', function (): void {
    WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'MARKETING']);
    WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Travel']);

    $response = $this->actingAs($this->user)->get(route('app.signatures.index', ['search' => 'marketing']));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('signatures.data', 1)
        ->where('filters.search', 'marketing')
    );
});

test('signatures index returns all when no search query', function (): void {
    WorkspaceSignature::factory()->count(3)->create(['workspace_id' => $this->workspace->id]);

    $response = $this->actingAs($this->user)->get(route('app.signatures.index'));

    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->has('signatures.data', 3)
        ->where('filters.search', '')
    );
});

// Member authorization tests
test('member can create signature', function (): void {
    $member = User::factory()->create(['account_id' => $this->workspace->account_id]);
    $this->workspace->members()->attach($member->id, membershipPivot('member'));
    $member->update(['current_workspace_id' => $this->workspace->id]);

    $response = $this->actingAs($member)->post(route('app.signatures.store'), [
        'name' => 'Test Signature',
        'content' => '#test #signature',
    ]);

    $response->assertRedirect();
    expect($this->workspace->signatures()->count())->toBe(1);
});

test('update signature validates required fields', function (): void {
    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $response = $this->actingAs($this->user)->put(route('app.signatures.update', $signature), []);

    $response->assertSessionHasErrors(['name', 'content']);
});

test('a signature that fails validation returns to the page it came from with the errors', function (): void {
    $this->actingAs($this->user)
        ->from(route('app.signatures.index', ['search' => 'New']))
        ->post(route('app.signatures.store'), ['name' => '', 'content' => ''])
        ->assertRedirect(route('app.signatures.index', ['search' => 'New']))
        ->assertSessionHasErrors(['name', 'content']);

    $signature = WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->user)
        ->from(route('app.signatures.index', ['search' => 'Upd']))
        ->put(route('app.signatures.update', $signature), ['name' => '', 'content' => ''])
        ->assertRedirect(route('app.signatures.index', ['search' => 'Upd']))
        ->assertSessionHasErrors(['name', 'content']);

    $this->assertDatabaseCount('workspace_signatures', 1);
});

test('signatures index says whether the workspace has any signature, independent of the search', function (): void {
    $this->actingAs($this->user)
        ->get(route('app.signatures.index'))
        ->assertInertia(fn ($page) => $page->where('hasData', false)->has('signatures.data', 0));

    WorkspaceSignature::factory()->create(['workspace_id' => $this->workspace->id, 'name' => 'Marketing']);
    WorkspaceSignature::factory()->create(['workspace_id' => Workspace::factory()->create()->id, 'name' => 'Foreign']);

    $this->actingAs($this->user)
        ->get(route('app.signatures.index', ['search' => 'nothing-matches']))
        ->assertInertia(fn ($page) => $page->where('hasData', true)->has('signatures.data', 0));
});
