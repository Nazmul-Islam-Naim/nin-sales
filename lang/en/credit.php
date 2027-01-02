<?php

// spec: 031-credit-approval
return [
    'title' => 'Credit approvals', 'subtitle' => 'Requests to sell on credit over the limit', 'subtitle_own' => 'Requests you sent', 'new_count' => 'waiting',
    'state_label' => 'State', 'all' => 'All',
    'state' => ['pending' => 'Waiting', 'approved' => 'Approved', 'used' => 'Sold', 'rejected' => 'Rejected', 'expired' => 'Expired', 'cancelled' => 'Replaced'],
    'credit_amount' => 'Credit in this sale', 'total' => 'Sale total', 'due_before' => 'Due before', 'limit' => 'Limit', 'due_after' => 'Total due after', 'over_by' => 'Over the limit by',
    'requested' => ':name, :time', 'decided' => 'Decided: :name, :time', 'note' => 'Why it is needed', 'note_hint' => 'The person who approves reads this.', 'reason' => 'Reason',
    'approve' => 'Approve', 'reject' => 'Reject', 'reject_title' => 'Reject request', 'reject_text' => 'The staff member sees this reason.', 'back' => 'Go back',
    'approved_toast' => 'Approved.', 'rejected_toast' => 'Rejected.',
    'empty' => 'No request is waiting', 'empty_state' => 'No request in this state',
    'ask_title' => 'Approval needed', 'ask' => 'Ask for approval', 'needed' => 'This sale takes the shop over its credit limit. It needs an approval before it can be saved.',
    'waiting' => 'Waiting for approval. Keep this page open; the answer appears here.', 'ready' => 'Approved. Save it now.', 'refused' => 'Not approved.', 'ended' => 'The request has expired. Press save again to send a new one.',
    'approved_by' => 'Approved by :name.',
    'hint' => [
        'approval' => 'Over the credit limit. Saving will ask for an approval.', 'approved' => 'Over the credit limit, but approved.',
        'block' => 'Over the credit limit, so it cannot be saved on credit. Collect first.',
    ],
    'errors' => [
        'blocked' => 'The credit limit is :limit and this sale would make the due :due. Credit over the limit is not allowed.',
        'not_pending' => 'This request is no longer waiting.', 'not_needed' => 'No approval is needed now. Save again.',
    ],
];
