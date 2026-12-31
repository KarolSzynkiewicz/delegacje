<?php

namespace App\Http\Controllers;

use App\Enums\OfficeLeaveType;
use App\Models\OfficeLeaveRequest;
use App\Services\OfficeLeaveApproverResolver;
use App\Services\OfficeLeaveBalanceService;
use App\Services\OfficeLeaveRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OfficeLeaveRequestController extends Controller
{
    public function index(Request $request, OfficeLeaveBalanceService $balance): View
    {
        $user = $request->user();
        $profile = $user->officeProfile;
        $leave = $profile ? $balance->forProfile($profile) : null;
        $requests = $profile
            ? $profile->leaveRequests()->with(['currentApprover', 'currentApproval'])->paginate(20)
            : collect();

        return view('mine.leave.index', [
            'leave' => $leave,
            'requests' => $requests,
            'profile' => $profile,
        ]);
    }

    public function create(Request $request, OfficeLeaveBalanceService $balance, OfficeLeaveApproverResolver $approvers): View|RedirectResponse
    {
        $profile = $request->user()->officeProfile;
        if (! $profile) {
            return redirect()
                ->route('mine.leave.index')
                ->with('error', 'Wniosek o urlop wymaga profilu biurowego.');
        }

        $routing = ['notices' => [], 'auto_approve' => false, 'error' => null];
        try {
            $resolved = $approvers->resolve($request->user());
            $routing['notices'] = $resolved['notices'];
            $routing['auto_approve'] = $resolved['auto_approve'];
        } catch (ValidationException $e) {
            $routing['error'] = collect($e->errors())->flatten()->first();
        }

        return view('mine.leave.create', [
            'leave' => $balance->forProfile($profile),
            'types' => OfficeLeaveType::options(),
            'requestModel' => null,
            'routing' => $routing,
        ]);
    }

    public function store(Request $request, OfficeLeaveRequestService $service): RedirectResponse
    {
        $validated = $this->validated($request);
        $leaveRequest = $service->submit($request->user(), $validated);
        $notices = $leaveRequest->routingNotices();

        $redirect = redirect()
            ->route('mine.leave.show', $leaveRequest)
            ->with(
                'success',
                $leaveRequest->status === \App\Enums\OfficeLeaveRequestStatus::Approved
                    ? 'Wniosek złożony i zatwierdzony automatycznie.'
                    : 'Wniosek złożony. Czeka na zatwierdzenie w zadaniach.'
            );

        if ($notices !== []) {
            $redirect->with('warning', implode(' ', $notices));
        }

        return $redirect;
    }

    public function show(Request $request, OfficeLeaveRequest $leaveRequest): View
    {
        $this->authorizeRequest($request, $leaveRequest);
        $leaveRequest->load(['days', 'events.actor', 'currentApprover', 'currentApproval', 'decidedBy', 'user']);

        return view('mine.leave.show', [
            'leaveRequest' => $leaveRequest,
        ]);
    }

    public function edit(Request $request, OfficeLeaveRequest $leaveRequest, OfficeLeaveBalanceService $balance): View
    {
        $this->authorizeRequest($request, $leaveRequest);
        abort_unless($leaveRequest->isPending() && $leaveRequest->isOwner($request->user()), 403);

        $profile = $request->user()->officeProfile;
        abort_unless($profile, 403);

        return view('mine.leave.create', [
            'leave' => $balance->forProfile($profile, null, $leaveRequest->id),
            'types' => OfficeLeaveType::options(),
            'requestModel' => $leaveRequest,
        ]);
    }

    public function update(Request $request, OfficeLeaveRequest $leaveRequest, OfficeLeaveRequestService $service): RedirectResponse
    {
        $this->authorizeRequest($request, $leaveRequest);
        $validated = $this->validated($request);
        $service->updatePending($leaveRequest, $request->user(), $validated);

        return redirect()
            ->route('mine.leave.show', $leaveRequest)
            ->with('success', 'Zaktualizowano wniosek. Dni zostały przeliczone.');
    }

    /**
     * @return array{type: string, starts_on: string, ends_on: string, notes: ?string}
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::enum(OfficeLeaveType::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
    }

    private function authorizeRequest(Request $request, OfficeLeaveRequest $leaveRequest): void
    {
        $user = $request->user();
        if ($leaveRequest->isOwner($user) || $user->isAdmin()) {
            return;
        }

        abort(403);
    }
}
