<?php

namespace App\Services;

use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\AuditLog;
use Modules\Members\Models\members as Member;

/**
 * Résolution centralisée de la fiche membre active pour une identité de
 * connexion. Ne jamais utiliser aveuglément member_accounts.member_id :
 * seule la table member_account_members, les statuts locaux et l'état de
 * l'association font foi.
 */
class ActiveMemberResolver
{
    public const SESSION_KEY = 'active_member_association_id';

    /**
     * @return Collection<int, Member>
     */
    public function availableMembers(LoginIdentity $identity): Collection
    {
        $query = DB::table('member_account_members as mam')
            ->join('members as m', 'm.id', '=', 'mam.member_id')
            ->leftJoin('associations as a', 'a.id', '=', 'm.association_id')
            ->where('mam.actif', true)
            ->where('m.en_attente_rattachement', false)
            ->orderBy('a.nom')
            ->select('m.*');

        if ($identity->type === LoginIdentity::TYPE_MEMBER_ACCOUNT) {
            $query->where('mam.member_account_id', $identity->id);
        } else {
            $query->where('mam.user_id', $identity->id);
        }

        $members = $query->get()
            ->map(fn ($row) => Member::withoutGlobalScopes()->hydrate([(array) $row])->first())
            ->filter(fn (Member $member) => $member !== null)
            ->values();

        // Repli contrôlé pour les comptes historiques créés avant la table de
        // liaison : seul le member_id d'origine est concerné, et uniquement
        // s'il n'existe aucune liaison explicite pour ce compte.
        if ($members->isEmpty() && $identity->type === LoginIdentity::TYPE_MEMBER_ACCOUNT) {
            $legacyAccount = DB::table('member_accounts')->where('id', $identity->id)->first();
            $hasLinks = DB::table('member_account_members')
                ->where('member_account_id', $identity->id)
                ->exists();

            if ($legacyAccount && ! $hasLinks && $legacyAccount->member_id) {
                $legacyMember = Member::withoutGlobalScopes()->find($legacyAccount->member_id);
                if ($legacyMember && $this->isUsable($legacyMember)) {
                    $members->push($legacyMember);
                }
            }
        }

        return $members->filter(fn (Member $member) => $this->isUsable($member))->values();
    }

    public function isUsable(Member $member): bool
    {
        if ((bool) $member->en_attente_rattachement || ! AccountStatus::isMemberAllowed($member)) {
            return false;
        }

        $association = $member->association_id
            ? DB::table('associations')->where('id', $member->association_id)->first()
            : null;

        return $association !== null && $association->statut !== 'suspendue';
    }

    public function resolve(LoginIdentity $identity, ?int $associationId = null): ?Member
    {
        $available = $this->availableMembers($identity);

        if ($associationId !== null) {
            return $available->first(fn (Member $member) => (int) $member->association_id === $associationId);
        }

        $sessionId = app()->bound('session') && request()->hasSession()
            ? request()->session()->get(self::SESSION_KEY)
            : null;

        if ($sessionId !== null) {
            $selected = $available->first(fn (Member $member) => (int) $member->association_id === (int) $sessionId);
            if ($selected) {
                return $selected;
            }
        }

        return $available->count() === 1 ? $available->first() : null;
    }

    public function select(LoginIdentity $identity, int $associationId): Member
    {
        $member = $this->resolve($identity, $associationId);
        abort_unless($member !== null, 403, 'Association non rattachée, inactive ou fiche membre indisponible.');

        request()->session()->put(self::SESSION_KEY, $associationId);

        AuditLog::create([
            'association_id' => $associationId,
            'user_id' => $identity->type === LoginIdentity::TYPE_USER ? $identity->id : null,
            'action' => 'selection_association_membre',
            'model_type' => 'members',
            'model_id' => $member->id,
            'ip_address' => request()->ip(),
        ]);

        return $member;
    }

    public function clear(): void
    {
        if (app()->bound('session') && request()->hasSession()) {
            request()->session()->forget(self::SESSION_KEY);
        }
    }

    public function link(int $memberId, LoginIdentity $identity): void
    {
        $member = Member::withoutGlobalScopes()->findOrFail($memberId);
        $row = [
            'member_id' => $memberId,
            'association_id' => $member->association_id,
            'actif' => true,
            'updated_at' => now(),
        ];

        if ($identity->type === LoginIdentity::TYPE_MEMBER_ACCOUNT) {
            $row['member_account_id'] = $identity->id;
            $row['user_id'] = null;
            $existing = DB::table('member_account_members')
                ->where('member_account_id', $identity->id)
                ->where('member_id', $memberId)
                ->first();
        } else {
            $row['user_id'] = $identity->id;
            $row['member_account_id'] = null;
            $existing = DB::table('member_account_members')
                ->where('user_id', $identity->id)
                ->where('member_id', $memberId)
                ->first();
        }

        if ($existing) {
            DB::table('member_account_members')->where('id', $existing->id)->update($row);
        } else {
            DB::table('member_account_members')->insert($row + ['created_at' => now()]);
        }
    }
}
