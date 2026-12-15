<?php

use App\Models\User;
use App\Modules\Core\Models\AuditEvent;
use App\Modules\Identity\Services\EffectivePermissionService;
use Illuminate\Support\Facades\DB;
use Tests\Support\MatrixFixture as Matrix;
use Tests\Support\RoleMatrix;

// Role changes through the real route: one representative role per actor and target kind (see RoleChangeMatrixTest for the full grid).
// Also asserts the audit row's actor, target, before/after, reason, IP and user agent.

const HTTP_IP = '203.0.113.9';
const HTTP_AGENT = 'MatrixTest/1.0';

dataset('matrix actors', fn () => collect(RoleMatrix::ACTORS)->mapWithKeys(fn ($a) => [$a => [$a]])->all());

it('changes a role through the route as the matrix says, with a full audit row', function (string $actorRole) {
    $actor = RoleMatrix::actor($actorRole);
    $targets = RoleMatrix::targets($actorRole, $actor);
    $cells = Matrix::roleChanges();
    $role = 'homeroom_teacher';
    $errors = [];

    foreach (['assign', 'remove'] as $action) {
        $expected = $cells["{$action}|{$actorRole}|{$role}"];
        foreach (RoleMatrix::KINDS as $kind) {
            if ($expected[$kind] === 'n/a') {
                continue;
            }
            $want = RoleMatrix::knownDivergence($action, $actorRole, $role, $kind) ? 'allow' : $expected[$kind];
            $label = "{$actorRole} ".($want === 'allow' ? 'may' : 'must NOT')." {$action} {$role} via HTTP on {$kind}";
            DB::beginTransaction();
            try {
                $target = User::findOrFail($targets[$kind]);
                if ($action === 'remove') {
                    $target->assignRole($role);
                }
                $target = User::findOrFail($target->id);
                $before = $target->getRoleNames()->sort()->values()->all();
                $auditsBefore = AuditEvent::count();
                $version = app(EffectivePermissionService::class)->userVersion($target);
                $body = ['reason' => 'Matrix check reason', 'version' => $version];

                $call = $this->actingAs(User::findOrFail($actor->id))->withHeader('User-Agent', HTTP_AGENT)->withServerVariables(['REMOTE_ADDR' => HTTP_IP]);
                $response = $action === 'assign'
                    ? $call->post(route('identity.user-roles.assign', $target), $body + ['role' => $role])
                    : $call->delete(route('identity.user-roles.remove', [$target, $role]), $body);

                $after = User::findOrFail($target->id)->getRoleNames()->sort()->values()->all();
                $audit = AuditEvent::count() > $auditsBefore ? AuditEvent::latest('id')->first() : null;
                $refused = $response->getStatusCode() === 403 || ($response->isRedirect() && session()->has('errors'));

                if ($want === 'allow') {
                    if ($refused || ! $response->isRedirect()) {
                        $errors[] = "{$label}: refused (status {$response->getStatusCode()})";
                    } elseif (! $audit || $audit->actor_id !== $actor->id || $audit->entity_id !== (string) $target->id
                        || $audit->ip_address !== HTTP_IP || $audit->user_agent !== HTTP_AGENT
                        || ($audit->after_json['reason'] ?? null) !== 'Matrix check reason'
                        || ! isset($audit->before_json['roles'], $audit->after_json['roles'])) {
                        $errors[] = "{$label}: audit row incomplete";
                    }
                } elseif (! $refused) {
                    $errors[] = "{$label}: was not refused (status {$response->getStatusCode()})";
                } elseif ($after !== $before || $audit !== null) {
                    $errors[] = "{$label}: refused, but something changed";
                }
            } finally {
                DB::rollBack();
            }
        }
    }

    expect($errors)->toBe([]);
})->with('matrix actors');
