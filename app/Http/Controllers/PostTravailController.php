<?php

namespace App\Http\Controllers;

use App\Services\PostTravailService;
use App\Models\Approvisionnement;
use App\Models\PostTravail;
use App\Models\Vehicule;
use App\Support\CurrentPostTravail;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PostTravailController extends Controller
{
    public function __construct(private readonly PostTravailService $service)
    {
    }

    public function initialSetup()
    {
        if (! $this->service->initialSetupAvailable()) {
            return redirect()->route('postes.select');
        }

        return view('post-travails.initial-setup');
    }

    public function storeInitialSetup(Request $request)
    {
        if (! $this->service->initialSetupAvailable()) {
            return redirect()->route('postes.select');
        }

        $result = $this->service->storeInitialSetup($request);
        CurrentPostTravail::set($result['data']->id);

        return redirect()->route('dashboard')->with('success', $result['message']);
    }

    public function index(Request $request)
    {
        $result = $this->service->index($request);

        return view('post-travails.index', $result['data']);
    }

    public function create()
    {
        $result = $this->service->formData();

        return $this->form($result['data']['record'], $result['data']['users'], 'Créer un poste de travail');
    }

    public function store(Request $request)
    {
        $result = $this->service->store($request);

        return to_route('post-travails.index')->with('success', $result['message']);
    }

    public function show(int $id)
    {
        $result = $this->service->show($id);

        return view('post-travails.show', $result['data']);
    }

    public function report(Request $request, int $id): Response
    {
        $pdf = $this->service->report($request, $id);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="rapport-poste-'.$id.'.pdf"',
        ]);
    }

    public function reports(Request $request)
    {
        $validated = $request->validate([
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'post_id' => ['nullable', 'integer', 'exists:post_travails,id'],
        ]);
        $dateDebut = Carbon::parse($validated['date_debut'] ?? now()->subDays(29)->toDateString())->startOfDay();
        $dateFin = Carbon::parse($validated['date_fin'] ?? now()->toDateString())->endOfDay();
        $postId = CurrentPostTravail::id();

        if ($postId === null) {
            abort_unless(CurrentPostTravail::isGlobal() && auth()->user()?->hasRole('admin'), 403);
            $postId = isset($validated['post_id'])
                ? (int) $validated['post_id']
                : PostTravail::query()->where('actif', true)->orderBy('libele')->value('id');
        } elseif (isset($validated['post_id'])) {
            abort_unless((int) $validated['post_id'] === $postId, 403);
        }

        $post = $postId ? PostTravail::query()->where('actif', true)->findOrFail($postId) : null;
        $availablePosts = auth()->user()?->hasRole('admin')
            ? PostTravail::query()->where('actif', true)->orderBy('libele')->get(['id', 'libele'])
            : collect();

        $days = $dateDebut->copy()->startOfDay()->diffInDays($dateFin->copy()->startOfDay()) + 1;
        $monthly = $days > 31;
        $periodStart = $monthly ? $dateDebut->copy()->startOfMonth() : $dateDebut->copy()->startOfDay();
        $periodEnd = $monthly ? $dateFin->copy()->startOfMonth() : $dateFin->copy()->startOfDay();
        $period = CarbonPeriod::create($periodStart, $monthly ? '1 month' : '1 day', $periodEnd);
        $buckets = collect($period)->map(function (Carbon $date) use ($monthly) {
            $key = $date->format($monthly ? 'Y-m' : 'Y-m-d');

            return [
                'key' => $key,
                'label' => $date->format($monthly ? 'm/Y' : 'd/m'),
                'vehicules' => 0,
                'approvisionnements' => 0,
            ];
        })->keyBy('key');

        if ($post) {
            Vehicule::query()
                ->where('post_travail_id', $post->id)
                ->whereBetween('created_at', [$dateDebut, $dateFin])
                ->pluck('created_at')
                ->each(function ($createdAt) use ($buckets, $monthly) {
                    $key = Carbon::parse($createdAt)->format($monthly ? 'Y-m' : 'Y-m-d');
                    if ($buckets->has($key)) {
                        $bucket = $buckets->get($key);
                        $bucket['vehicules']++;
                        $buckets->put($key, $bucket);
                    }
                });

            Approvisionnement::query()
                ->where('posttravail_id', $post->id)
                ->where('confirm', true)
                ->whereBetween('created_at', [$dateDebut, $dateFin])
                ->pluck('created_at')
                ->each(function ($createdAt) use ($buckets, $monthly) {
                    $key = Carbon::parse($createdAt)->format($monthly ? 'Y-m' : 'Y-m-d');
                    if ($buckets->has($key)) {
                        $bucket = $buckets->get($key);
                        $bucket['approvisionnements']++;
                        $buckets->put($key, $bucket);
                    }
                });
        }

        $chartData = $buckets->values();
        $maxValue = max(1, (int) $chartData->max(fn ($row) => max($row['vehicules'], $row['approvisionnements'])));
        $chartData = $chartData->map(function ($row) use ($maxValue) {
            $row['vehicules_height'] = max(3, (int) round($row['vehicules'] / $maxValue * 180));
            $row['approvisionnements_height'] = max(3, (int) round($row['approvisionnements'] / $maxValue * 180));

            return $row;
        });

        return view('reports.index', compact(
            'post',
            'availablePosts',
            'dateDebut',
            'dateFin',
            'chartData',
            'monthly',
        ));
    }

    public function edit(int $id)
    {
        $result = $this->service->formData($id);

        return $this->form($result['data']['record'], $result['data']['users'], 'Modifier le poste de travail');
    }

    public function update(Request $request, int $id)
    {
        $result = $this->service->update($request, $id);

        return to_route('post-travails.index')->with('success', $result['message']);
    }

    public function destroy(int $id)
    {
        $result = $this->service->delete($id);
        $flash = $result['deleted'] ? 'success' : 'error';

        return to_route('post-travails.index')->with($flash, $result['message']);
    }

    private function form($record, $users, string $title)
    {
        return view('post-travails.form', compact('title', 'record', 'users'));
    }
}
