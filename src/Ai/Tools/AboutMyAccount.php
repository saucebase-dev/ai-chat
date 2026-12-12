<?php

namespace Modules\AiChat\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\AiChat\Usage;
use Stringable;

/**
 * Read-only facts about the signed-in user, from whichever modules are installed.
 *
 * The example of a tool that reads the app's own data. Copy it for yours: take
 * the user in the constructor, never an id the model passes, so the model can
 * only ever see the account it is talking to.
 */
class AboutMyAccount implements Tool
{
    public const string NAME = 'about_my_account';

    public function __construct(protected Model $user) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): Stringable|string
    {
        return 'Look up the signed-in user\'s own account: their name, email, when they joined, their plan and limits, and their current workspace. Call this before answering any question about the user\'s account.';
    }

    public function handle(Request $request): Stringable|string
    {
        $user = $this->user;

        $account = [
            'name' => $user->getAttribute('name'),
            'email' => $user->getAttribute('email'),
            'member_since' => $user->getAttribute('created_at')?->toDateString(),
        ];

        // Billing module: the plan of whoever pays for the user, which can be their workspace.
        if (($owner = Usage::owner($user)) !== null) {
            $account['plan'] = [
                'name' => $owner->planName() ?? 'none',
                'paid' => $owner->hasPaidPlan(),
                'limits' => $owner->entitlements()->toArray(),
            ];
        }

        // Tenancy module.
        if (method_exists($user, 'currentTenant') && method_exists($user, 'tenantRole') && ($tenant = $user->currentTenant()) !== null) {
            $account['workspace'] = [
                'name' => $tenant->getAttribute('name'),
                'role' => $user->tenantRole($tenant)?->value,
            ];
        }

        return json_encode($account, JSON_THROW_ON_ERROR);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
