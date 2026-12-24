<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\Setting;
use App\Modules\Reporting\Actions\DeleteReportAssetAction;
use App\Modules\Reporting\Actions\SaveReportSettingsAction;
use App\Modules\Reporting\Actions\StoreReportAssetAction;
use App\Modules\Reporting\Http\Requests\SaveReportSettingsRequest;
use App\Modules\Reporting\Http\Requests\StoreReportAssetRequest;
use App\Modules\Reporting\Models\ReportAsset;
use App\Modules\Reporting\Models\ReportTemplate;
use App\Modules\Reporting\Support\ReportSettings;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Report branding: the head names and motto, the logos and stamp, the head signatures and each teacher's own signature. */
class ReportBrandingController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->authorize('open', ReportAsset::class);
        $canManage = $user->can('update', Setting::class);

        $assets = ReportAsset::query()
            ->when(! $canManage, fn ($q) => $q->where('slot', ReportAsset::slotFor(ReportAsset::SIGNATURE, $user->id)))
            ->when($canManage, fn ($q) => $q->where(fn ($w) => $w->whereIn('kind', ReportAsset::BRANDING_KINDS)->orWhere('slot', ReportAsset::slotFor(ReportAsset::SIGNATURE, $user->id))))
            ->get()->keyBy('slot');
        $present = fn (string $slot) => ($a = $assets->get($slot)) === null ? null : ['id' => $a->id, 'width' => $a->width, 'height' => $a->height, 'size' => $a->size, 'updated_at' => $a->updated_at?->toIso8601String()];

        return Inertia::render('reports/branding', [
            'can_manage' => $canManage,
            'settings' => $canManage ? collect(ReportSettings::all())->mapWithKeys(fn ($v, $k) => [str_replace('.', '_', $k) => $v])->all() : null,
            'setting_labels' => collect(ReportSettings::KEYS)->mapWithKeys(fn ($m, $k) => [str_replace('.', '_', $k) => $m[0]])->all(),
            'slots' => collect($canManage ? ReportAsset::BRANDING_KINDS : [])->mapWithKeys(fn ($k) => [$k => $present($k)])->all(),
            'own_signature' => $present(ReportAsset::slotFor(ReportAsset::SIGNATURE, $user->id)),
            'templates' => $canManage ? ReportTemplate::orderBy('id')->get(['key', 'name', 'version'])->all() : [],
        ]);
    }

    public function saveSettings(SaveReportSettingsRequest $request, SaveReportSettingsAction $action): RedirectResponse
    {
        $action->execute($request->settings(), $request->user());

        return back()->with('message', 'Report settings saved.');
    }

    public function storeAsset(StoreReportAssetRequest $request, StoreReportAssetAction $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated('kind'), $request->file('file'));

        return back()->with('message', 'Image saved.');
    }

    public function destroyAsset(Request $request, ReportAsset $asset, DeleteReportAssetAction $action): RedirectResponse
    {
        $action->execute($request->user(), $asset);

        return back()->with('message', 'Image removed.');
    }

    public function showAsset(ReportAsset $asset): StreamedResponse
    {
        $this->authorize('view', $asset);

        return Storage::disk(ReportAsset::DISK)->response($asset->path, null, ['Content-Type' => $asset->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
