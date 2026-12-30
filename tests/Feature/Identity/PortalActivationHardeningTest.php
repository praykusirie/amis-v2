<?php

use App\Modules\Identity\Actions\IssuePortalInviteAction;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Support\RouteSweep as Sweep;
use Tests\Support\World;

it('keys the hourly activation limit on the normalised identifier, so one phone typed two ways shares a bucket', function () {
    $limits = fn (string $identifier) => collect(RateLimiter::limiter('portal-activation')(Request::create('/portal/activate', 'POST', ['identifier' => $identifier])))
        ->map(fn ($l) => $l->key)->all();

    expect($limits('0712 000 111'))->toBe($limits('+255712000111'))
        ->and($limits('MAMA@Example.test'))->toBe($limits('mama@example.test'));
});

it('regenerates the session id when an account is activated', function () {
    $store = new class('spy', new ArraySessionHandler(120)) extends Store
    {
        public int $regenerations = 0;

        public function regenerate($destroy = false)
        {
            $this->regenerations++;

            return parent::regenerate($destroy);
        }
    };
    config(['session.driver' => 'spy']);
    app('session')->extend('spy', fn () => $store);

    $world = new World('primary');
    $world->guardian->update(['email' => 'mama@example.test', 'phone_e164' => '+255712000111', 'phone' => '0712000111']);
    $code = app(IssuePortalInviteAction::class)->execute($world->guardian, 'code', Sweep::userFor('admin'))['secret'];
    $this->post(route('portal.activate.store'), ['identifier' => '+255712000111', 'code' => $code, 'password' => 'Secret123x', 'password_confirmation' => 'Secret123x'])->assertRedirect();

    expect($store->regenerations)->toBeGreaterThan(0);
});
