<?php

namespace App\Modules\Portal\Support;

use App\Modules\Identity\Policies\ParentChildPolicy;
use App\Modules\Identity\Support\OwnChildren;
use Illuminate\Http\Request;

/** Resolves {id} to one of the signed-in guardian's children. ANY miss (not mine, left, unknown, malformed) is a 404; never a fallback to another child. */
final class PortalChild
{
    /** @return array{id: int, name: string, class: ?string, section: ?string, has_photo: bool} */
    public static function resolve(Request $request, string $id): array
    {
        $user = $request->user();
        abort_unless(ctype_digit($id) && app(ParentChildPolicy::class)->viewChild($user, (int) $id), 404);

        return OwnChildren::forUser($user)->find($id) ?? abort(404);
    }

    /**
     * The switcher: every child, id and name only.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function switcher(Request $request): array
    {
        return array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name']], OwnChildren::forUser($request->user())->all());
    }
}
