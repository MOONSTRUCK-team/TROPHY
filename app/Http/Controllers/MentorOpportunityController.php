<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Opportunity;
use App\Services\Opportunities\OpportunityLifecycle;
use Illuminate\Http\Request;

class MentorOpportunityController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->isActive() && $request->user()->role === UserRole::Mentor, 403);

        return view('account.opportunities', ['opportunities' => Opportunity::where('created_by', $request->user()->id)
            ->latest('id')->paginate(12)]);
    }

    public function store(Request $request, OpportunityLifecycle $lifecycle)
    {
        $lifecycle->propose($request->user(), $request->only(['title', 'description', 'type', 'category', 'source', 'external_link', 'starts_at', 'occurs_at',
            'thematic_area', 'type_tags', 'eligible_regions', 'availability_status', 'organisation', 'summary', 'status_notes']),
            (int) $request->session()->get('credential_version'));

        return redirect()->route('account.opportunities')->with('status', 'Opportunity submitted for administrator review. It remains private until approved.');
    }
}
