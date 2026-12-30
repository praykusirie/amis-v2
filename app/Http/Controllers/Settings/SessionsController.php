<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Modules\Core\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** The signed-in user's OWN browser sessions (database driver): a device label and the last activity, never an IP, a session id or the raw user agent. */
class SessionsController extends Controller
{
    public function index(Request $request): Response
    {
        if (! $this->supported()) {
            return Inertia::render('settings/sessions', ['supported' => false, 'sessions' => []]);
        }

        $current = $request->session()->getId();
        $rows = DB::table($this->table())->where('user_id', $request->user()->id)->orderByDesc('last_activity')->get(['id', 'user_agent', 'last_activity']);

        return Inertia::render('settings/sessions', [
            'supported' => true,
            'sessions' => $rows->map(fn ($r) => [
                'device' => self::device((string) $r->user_agent),
                'last_active' => Carbon::createFromTimestamp((int) $r->last_activity, 'Africa/Dar_es_Salaam')->format('D j M Y, H:i'),
                'current' => $r->id === $current,
            ])->values()->all(),
        ]);
    }

    public function destroyOthers(Request $request): RedirectResponse
    {
        abort_unless($this->supported(), 404);

        $count = DB::table($this->table())->where('user_id', $request->user()->id)->where('id', '!=', $request->session()->getId())->delete();
        AuditService::log($request->user(), 'session.others_signed_out', 'user', $request->user()->id, null, ['count' => $count]);

        return back()->with('message', $count === 0 ? 'There were no other devices.' : 'Signed out of your other devices.');
    }

    private function supported(): bool
    {
        return config('session.driver') === 'database';
    }

    private function table(): string
    {
        return (string) config('session.table', 'sessions');
    }

    /** A small "Browser on System" label; unknown agents read "Unknown device". */
    public static function device(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') || str_contains($agent, 'CriOS/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => null,
        };
        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $browser === null && $system === null ? 'Unknown device' : trim(($browser ?? 'Browser').($system !== null ? " on {$system}" : ''));
    }
}
