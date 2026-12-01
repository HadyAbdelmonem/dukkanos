<?php

declare(strict_types=1);

return [
    // Flash messages
    'invited' => 'Invitation sent.',
    'suspended' => 'Member suspended.',
    'reactivated' => 'Member reactivated.',
    'removed' => 'Member removed.',
    'invite_accepted' => 'Invitation accepted. Welcome to the business.',
    'invite_declined' => 'Invitation declined.',

    // Validation
    'role_not_in_business' => 'The selected role does not belong to this business.',
    'user_not_found' => 'No user exists with that email address.',
    'already_member' => 'This user is already a member of the business.',
    'not_your_invite' => 'This invitation is not yours.',
    'invite_not_pending' => 'This invitation is no longer pending.',
    'last_owner' => 'The last active owner cannot be suspended or removed. Assign another owner first.',

    // Pages
    'members' => 'Members',
    'no_members' => 'No members yet.',
    'invite_member' => 'Invite member',
    'invite_hint' => 'Invite an existing user by email and pick their role. They accept from their invitations page.',
    'email' => 'Email',
    'role' => 'Role',
    'branch_scope' => 'Branch scope (optional)',
    'branch_scope_hint' => 'Leave empty for the role to cover all branches, or pick one branch to restrict it to.',
    'all_branches' => 'All branches',
    'status' => 'Status',
    'invited_at' => 'Invited at',
    'joined_at' => 'Joined at',
    'suspend' => 'Suspend',
    'reactivate' => 'Reactivate',
    'remove' => 'Remove',
    'suspend_confirm' => 'This member loses access immediately. They can be reactivated later.',
    'remove_confirm' => 'The member and their roles will be deleted. This cannot be undone.',
    'invites' => 'My invitations',
    'no_invites' => 'No pending invitations.',
    'accept' => 'Accept',
    'decline' => 'Decline',
    'cash_account_not_in_business' => 'The selected cash account does not belong to this business.',
    'cash_account_scope' => 'Cash-account scope (optional)',
    'cash_account_scope_hint' => 'Leave empty for the role to cover all accounts, or pick one account to restrict it to — a cashier sees and uses only their assigned account.',
    'all_cash_accounts' => 'All accounts',
];
