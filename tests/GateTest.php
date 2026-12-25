<?php

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Plain;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use OakStack\Rbac\Permission;

class Document extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}

class DocumentPolicy
{
    public function update(Plain $user, Document $document): Response
    {
        return $document->owner_id === $user->id ? Response::allow() : Response::deny('Not your document.');
    }

    public function create(Plain $user): bool
    {
        return $user->name !== 'Trainee';
    }

    public function forceDelete(): bool
    {
        return false;
    }
}

beforeEach(fn () => Gate::policy(Document::class, DocumentPolicy::class));

it('needs the permission and the policy when a record is given', function () {
    role('author', ['documents.update', 'documents.create', 'documents.force-delete', 'documents.print']);
    $author = user('Author', 'author');
    $reader = user('Reader');
    $mine = new Document(['owner_id' => $author->id]);
    $theirs = new Document(['owner_id' => $reader->id]);

    expect($author->can('documents.update', $mine))->toBeTrue()
        ->and($author->can('documents.update', $theirs))->toBeFalse()
        ->and(Gate::forUser($author)->inspect('documents.update', $theirs)->message())->toBe('Not your document.')
        ->and($reader->can('documents.update', $theirs))->toBeFalse()          // owner, but no permission
        ->and($author->can('documents.force-delete', $mine))->toBeFalse()       // forceDelete()
        ->and($author->can('documents.print', $mine))->toBeTrue()               // the policy says nothing
        ->and($author->can('documents.create', Document::class))->toBeTrue()
        ->and(user('Trainee', 'author')->can('documents.create', Document::class))->toBeFalse();
});

it('leaves plain policies and gates alone', function () {
    Gate::define('reports.view', fn ($user) => $user->name === 'Reader');
    $reader = user('Reader');

    expect($reader->can('update', new Document(['owner_id' => $reader->id])))->toBeTrue()
        ->and($reader->can('reports.view'))->toBeTrue()
        ->and(Gate::forUser(new Plain)->allows('stock.adjust'))->toBeFalse()
        ->and(Gate::allows('stock.adjust'))->toBeFalse();   // nobody signed in
});

it('lets a super admin pass everything but gives no other role', function () {
    role('super_admin');
    $boss = user('Boss', 'super_admin');

    expect($boss->can('anything.at-all'))->toBeTrue()
        ->and($boss->can('forceDelete', new Document))->toBeTrue()
        ->and($boss->hasRole('manager'))->toBeFalse();

    config(['rbac.super_admin' => null]);
    expect($boss->can('anything.at-all'))->toBeFalse();
});

it('asks the hooks of the application first', function () {
    role('super_admin');   // the hook is in AppServiceProvider

    expect(user('Banned', 'super_admin')->can('stock.adjust'))->toBeFalse()
        ->and(user('Boss', 'super_admin')->can('stock.adjust'))->toBeTrue();
});

it('guards routes', function () {
    Route::get('adjust', fn () => 'ok')->middleware('permission:stock.adjust,stock.count');
    Route::get('reports', fn () => 'ok')->middleware('role:manager,admin');
    role('manager', ['stock.count']);
    role('super_admin');

    $this->getJson('adjust')->assertUnauthorized();
    $this->getJson('reports')->assertUnauthorized();

    $this->actingAs(user('Nobody'))->getJson('adjust')->assertForbidden();
    $this->getJson('reports')->assertForbidden();

    $this->actingAs(user('Manager', 'manager'))->getJson('adjust')->assertOk();
    $this->getJson('reports')->assertOk();

    $this->actingAs(user('Boss', 'super_admin'))->getJson('adjust')->assertOk();
    $this->getJson('reports')->assertForbidden();   // role: means the role

    $this->actingAs(new Plain)->getJson('adjust')->assertForbidden();
    $this->getJson('reports')->assertForbidden();
});

it('has blade directives', function () {
    role('admin', ['stock.adjust']);
    role('manager');
    $page = "@role('admin') A @else a @endrole @can('stock.adjust') C @endcan @hasanyrole('admin|manager') M @endhasanyrole";
    $render = fn ($user) => preg_replace('/\s+/', '', Blade::render($page.($user ? '' : ' '), deleteCachedView: true));

    expect($render(null))->toBe('a');
    $this->actingAs(user('Admin', 'admin'));
    expect($render(1))->toBe('ACM');
    $this->actingAs(user('Manager', 'manager'));
    expect($render(1))->toBe('aM');
    $this->actingAs(new Plain);
    expect($render(1))->toBe('a');
});
