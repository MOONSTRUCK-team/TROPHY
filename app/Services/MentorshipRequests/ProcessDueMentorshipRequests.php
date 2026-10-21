<?php

namespace App\Services\MentorshipRequests;

use App\Models\MentorshipRequest;
use Illuminate\Support\Facades\DB;

class ProcessDueMentorshipRequests
{
    public function execute(int $limit = 100): array
    {
        if ($limit < 1 || $limit > 100) {
            throw new \InvalidArgumentException('Batch limit must be between 1 and 100.');
        }
        $counts = ['expired' => 0, 'reminded' => 0];
        $instant = now('UTC')->format('Y-m-d H:i:s.uP');
        // Expiry first even during late catch-up. One bounded candidate list, then small locked units.
        $expiryIds = MentorshipRequest::where('status', 'pending')->where('expires_at', '<=', $instant)
            ->orderBy('expires_at')->limit($limit)->pluck('id');
        $remaining = $limit - $expiryIds->count();
        $reminderIds = $remaining > 0 ? MentorshipRequest::where('status', 'pending')->where('expires_at', '>', $instant)
            ->where('reminder_due_at', '<=', $instant)->whereNull('reminder_reserved_at')
            ->orderBy('reminder_due_at')->limit($remaining)->pluck('id') : collect();
        foreach ($expiryIds->merge($reminderIds) as $id) {
            $result = DB::transaction(function () use ($id) {
                $snapshot = MentorshipRequest::find($id, ['id', 'requester_id', 'mentor_profile_id']);
                if (! $snapshot) {
                    return null;
                }
                app(MentorshipRequestContext::class)->lock($snapshot->requester_id, $snapshot->mentor_profile_id);
                $request = MentorshipRequest::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($request->expireIfDue()) {
                    return 'expired';
                }
                if ($request->status->value === 'pending' && ! $request->reminder_reserved_at
                    && now('UTC')->gte($request->reminder_due_at) && now('UTC')->lt($request->expires_at)) {
                    $request->forceFill(['reminder_reserved_at' => now('UTC')])->save();
                    app(MentorshipRequestMailDelivery::class)->reserve($request, 'reminder');

                    return 'reminded';
                }

                return null;
            });
            if ($result) {
                $counts[$result]++;
            }
        }

        return $counts;
    }
}
