<?php
const DENIED = "Your account doesn't have permission to do that.";

const CAN = [
    'reportLost'      => ['Student', 'Faculty/Staff'],
    'logFound'        => ['Student', 'Faculty/Staff', 'Security Guard', 'Administrator'],
    'claim'           => ['Student', 'Faculty/Staff'],
    'myItems'         => ['Student', 'Faculty/Staff'],
    'officeWork'      => ['Security Guard', 'Administrator'],
    'seePrivate'      => ['Security Guard', 'Administrator'],
    'reviewClaims'    => ['Security Guard', 'Administrator'],
    'reviewMatches'   => ['Security Guard', 'Administrator'],
    'viewDisposal'    => ['Security Guard', 'Administrator'],
    'approveDisposal' => ['Security Guard'],
    'auditLog'        => ['Administrator'],
    'reviewSignups'   => ['Administrator'],
    'resetPasswords'  => ['Administrator'],
];

function can(?array $actor, string $action): bool {
    return $actor !== null && in_array($actor['role_name'], CAN[$action] ?? [], true);
}

function require_actor(?array $actor): array {
    return $actor ?? throw new ApiError(401, 'Sign in first.');
}

function require_can(?array $actor, string $action): void {
    if (!can(require_actor($actor), $action)) throw new ApiError(403, DENIED);
}

function actions_for_role(string $role): array {
    return array_keys(array_filter(CAN, fn($roles) => in_array($role, $roles, true)));
}
