<?php

namespace App\Http\Controllers\Api;

use App\Services\PostTravailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PostTravailController extends ApiController
{
    public function __construct(private readonly PostTravailService $service)
    {
    }

    public function initialSetup(): JsonResponse
    {
        return $this->respond([
            'message' => 'Initialisation du poste de travail.',
            'data' => ['available' => $this->service->initialSetupAvailable()],
        ]);
    }

    public function storeInitialSetup(Request $request): JsonResponse
    {
        return $this->respond($this->service->storeInitialSetup($request), 201);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->respond($this->service->index($request));
    }

    public function create(): JsonResponse
    {
        return $this->respond($this->service->formData());
    }

    public function store(Request $request): JsonResponse
    {
        return $this->respond($this->service->store($request), 201);
    }

    public function show(int $id): JsonResponse
    {
        return $this->respond($this->service->show($id));
    }

    public function report(Request $request, int $id): Response
    {
        $pdf = $this->service->report($request, $id);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="rapport-poste-'.$id.'.pdf"',
        ]);
    }

    public function edit(int $id): JsonResponse
    {
        return $this->respond($this->service->formData($id));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->respond($this->service->update($request, $id));
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->respond($this->service->delete($id));
    }
}
