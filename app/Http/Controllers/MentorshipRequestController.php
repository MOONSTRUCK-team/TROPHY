<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\StoreMentorshipRequestRequest;
use App\Models\MentorProfile;
use App\Services\MentorshipRequests\CancelMentorshipRequest;
use App\Services\MentorshipRequests\CreateMentorshipRequest;
use App\Services\MentorshipRequests\DecideMentorshipRequest;
use App\Services\MentorshipRequests\MentorshipRequestProjection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MentorshipRequestController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user()->fresh();
        abort_unless($user->isActive() && $user->isRequester() && $user->credential_version === (int) $request->session()->get('credential_version'), 403);
        $rows = DB::table('mentorship_requests as r')->join('mentor_profiles as p', 'p.id', '=', 'r.mentor_profile_id')
            ->join('support_types as s', 's.id', '=', 'r.support_type_id')->where('r.requester_id', $user->id)
            ->orderByDesc('r.created_at')->orderByDesc('r.id')
            ->select(['r.id', 'r.status', 'r.created_at', 'r.expires_at', 'p.full_name as mentor_name', 's.name as support_name'])->paginate(20);
        $rows->setCollection($rows->getCollection()->map(fn ($row) => (array) $row));

        return view('mentorship-requests.index', ['requests' => $rows]);
    }

    public function show(Request $request, string $id)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $id), 404);
        $projection = app(MentorshipRequestProjection::class)->forViewer($request->user(), (int) $id, (int) $request->session()->get('credential_version'));

        return view('mentorship-requests.show', ['mentorship' => $projection]);
    }

    public function incoming(Request $request)
    {
        $user = $request->user()->fresh();
        abort_unless($user->isActive() && $user->role === UserRole::Mentor && $user->credential_version === (int) $request->session()->get('credential_version'), 403);
        $data = $request->validate(['request' => ['nullable', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $selected = isset($data['request']) ? app(MentorshipRequestProjection::class)->forViewer($user, (int) $data['request'], $user->credential_version) : null;
        $rows = DB::table('mentorship_requests as r')->join('support_types as s', 's.id', '=', 'r.support_type_id')
            ->where('r.mentor_user_id', $user->id)->orderByDesc('r.created_at')->orderByDesc('r.id')
            ->select(['r.id', 'r.status', 'r.created_at', 's.name as support_name'])->paginate(20);
        $rows->setCollection($rows->getCollection()->map(fn ($row) => (array) $row));

        return view('mentorship-requests.incoming', ['requests' => $rows, 'selected' => $selected]);
    }

    public function accept(Request $request, string $id, DecideMentorshipRequest $decide)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $id), 404);
        $return = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $record = $decide->accept($request->user(), (int) $id, (int) $request->session()->get('credential_version'));

        return redirect()->route('mentorship-requests.incoming', ['request' => $record->id, 'page' => (int) ($return['page'] ?? 1)])->with('status', 'Request is '.$record->status->value.'.');
    }

    public function decline(Request $request, string $id, DecideMentorshipRequest $decide)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $id), 404);
        $data = $request->validate(['decline_note' => ['nullable', 'string', 'max:1000'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);
        $return = $data;
        $record = $decide->decline($request->user(), (int) $id, (int) $request->session()->get('credential_version'), $data['decline_note'] ?? null);

        return redirect()->route('mentorship-requests.incoming', ['request' => $record->id, 'page' => (int) ($return['page'] ?? 1)])->with('status', 'Request is '.$record->status->value.'.');
    }

    public function cancel(Request $request, string $id, CancelMentorshipRequest $cancel)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $id), 404);
        $record = $cancel->execute($request->user(), (int) $id, (int) $request->session()->get('credential_version'));

        return redirect()->route('mentorship-requests.show', ['id' => $record->id])->with('status', 'Request is '.$record->status->value.'.');
    }

    public function store(StoreMentorshipRequestRequest $request, string $mentor, CreateMentorshipRequest $create)
    {
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $mentor), 404);
        $profile = MentorProfile::findOrFail((int) $mentor);
        $record = $create->execute($request->user(), $profile->id, $request->validated(), (int) $request->session()->get('credential_version'));

        return response()->view('mentors.show', ['mentor' => $record->admittedMentor, 'submittedRequestId' => $record->id]);
    }
}
