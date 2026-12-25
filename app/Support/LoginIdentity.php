<?php

namespace App\Support;

use App\Models\Users;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Association\Models\MemberAccount;

/**
 * Identité de connexion uniforme (compte utilisateur ou compte membre).
 * Permet aux services d'identité de traiter les deux guards sans duplication.
 */
class LoginIdentity
{
    public const TYPE_USER = 'users';

    public const TYPE_MEMBER_ACCOUNT = 'member_account';

    private function __construct(
        public readonly string $type,
        public readonly int $id,
        public readonly Authenticatable $model,
    ) {}

    public static function fromUser(Users $user): self
    {
        return new self(self::TYPE_USER, (int) $user->id, $user);
    }

    public static function fromMemberAccount(MemberAccount $account): self
    {
        return new self(self::TYPE_MEMBER_ACCOUNT, (int) $account->id, $account);
    }

    public static function fromRequest(\Illuminate\Http\Request $request): ?self
    {
        $user = $request->user('web');
        if ($user instanceof Users) {
            return self::fromUser($user);
        }

        $account = $request->user('member');
        if ($account instanceof MemberAccount) {
            return self::fromMemberAccount($account);
        }

        return null;
    }

    public function login(): string
    {
        return strtolower(trim((string) ($this->type === self::TYPE_USER
            ? $this->model->email
            : $this->model->login)));
    }

    public function isActive(): bool
    {
        if ($this->type === self::TYPE_USER) {
            /** @var Users $user */
            $user = $this->model;

            return AccountStatus::isUserAllowed($user) && $user->deactivated_at === null;
        }

        /** @var MemberAccount $account */
        $account = $this->model;

        return (bool) $account->actif && $account->deactivated_at === null;
    }

    public function requiresMfa(): bool
    {
        return (bool) ($this->type === self::TYPE_USER
            ? $this->model->requiresMfa()
            : $this->model->requiresMfa());
    }

    public function guard(): string
    {
        return $this->type === self::TYPE_USER ? 'web' : 'member';
    }
}
