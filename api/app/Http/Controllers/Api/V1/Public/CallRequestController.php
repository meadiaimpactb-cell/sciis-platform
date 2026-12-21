<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\CallRequestRequest;
use App\Services\Calls\CallRequests;
use Illuminate\Http\JsonResponse;

/** CALL — «اطلب اتصالًا»: the public form that feeds the call desk. */
class CallRequestController extends Controller
{
    public function __construct(private readonly CallRequests $requests) {}

    /** GET /public/call-request — is the form open, and the questions as the guide has them now. */
    public function show(): JsonResponse
    {
        return $this->ok($this->requests->form());
    }

    /** POST /public/call-request */
    public function store(CallRequestRequest $request): JsonResponse
    {
        abort_unless($this->requests->open(), 404);

        return $this->ok(['reference_no' => $this->requests->store($request->validated())->reference_no], 201);
    }
}
