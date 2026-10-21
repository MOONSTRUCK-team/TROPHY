<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMentorshipRequestRequest;
use App\Models\MentorProfile;
use App\Services\MentorshipRequests\CancelMentorshipRequest;
use App\Services\MentorshipRequests\CreateMentorshipRequest;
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
        $user = $request->user()->fresh();
        abort_unless($user->isActive() && $user->isRequester() && $user->credential_version === (int) $request->session()->get('credential_version'), 403);
        $row = DB::table('mentorship_requests as r')->join('mentor_profiles as p', 'p.id', '=', 'r.mentor_profile_id')
            ->join('support_types as s', 's.id', '=', 'r.support_type_id')->where('r.id', (int) $id)->where('r.requester_id', $user->id)
            ->first(['r.id', 'r.status', 'r.created_at', 'r.expires_at', 'r.message', 'r.decline_note', 'p.full_name as mentor_name', 's.name as support_name']);
        abort_unless($row, 404);

        return view('mentorship-requests.show', ['mentorship' => (array) $row]);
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
