<?php

namespace App\Services;

use App\Models\CrmAuditLog;
use App\Models\Farm;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FarmDeletionService
{
    public function deleteFarm(Farm $farm, User $actor): void
    {
        $this->deleteFarms(collect([$farm]), $actor);
    }

    public function deleteFarms(Collection $farms, User $actor): void
    {
        DB::transaction(function () use ($farms, $actor): void {
            $memberIds = collect();
            foreach ($farms as $farm) {
                $farmMemberIds = $farm->users()->pluck('users.id');
                $memberIds = $memberIds->merge($farmMemberIds);

                CrmAuditLog::create([
                    'farm_id' => $farm->id,
                    'user_id' => $actor->id,
                    'action' => 'Permanently deleted farm and farm records',
                    'module' => 'Directory',
                    'metadata' => [
                        'deleted_farm_id' => $farm->id,
                        'deleted_farm_name' => $farm->name,
                        'deleted_member_ids' => $farmMemberIds->all(),
                    ],
                ]);

                $farm->delete();
            }

            $this->deleteUnassignedMembers($memberIds, $actor);
        });
    }

    public function removeMember(Farm $farm, User $member, User $actor): void
    {
        DB::transaction(function () use ($farm, $member, $actor): void {
            CrmAuditLog::create([
                'farm_id' => $farm->id,
                'user_id' => $actor->id,
                'action' => 'Removed farm member from farm',
                'module' => 'Directory',
                'metadata' => [
                    'removed_user_id' => $member->id,
                    'role' => $member->role,
                ],
            ]);

            $farm->users()->detach($member->id);
            $this->deleteUnassignedMembers(collect([$member->id]), $actor);
        });
    }

    private function deleteUnassignedMembers(Collection $memberIds, User $actor): void
    {
        User::query()
            ->whereIn('id', $memberIds)
            ->where('id', '!=', $actor->id)
            ->whereIn('role', ['farmOwner', 'farmManager', 'farmWorker'])
            ->where(function ($query): void {
                $query->whereNull('crm_role')->orWhere('crm_role', '!=', 'admin');
            })
            ->where('is_global_crm_admin', false)
            ->whereDoesntHave('farms')
            ->get()
            ->each(function (User $member): void {
                $member->tokens()->delete();
                $member->delete();
            });
    }
}
