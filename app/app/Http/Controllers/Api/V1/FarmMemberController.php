<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Farm\UpdateFarmMemberRequest;
use App\Http\Resources\FarmMemberResource;
use App\Models\CrmAuditLog;
use App\Models\Farm;
use App\Models\User;
use App\Services\FarmDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FarmMemberController extends Controller
{
    public function index(Request $request, Farm $farm): JsonResponse
    {
        $this->authorizeMember($request, $farm);

        return response()->json(['data' => FarmMemberResource::collection($farm->users)]);
    }

    public function update(UpdateFarmMemberRequest $request, Farm $farm, User $user): JsonResponse
    {
        $this->authorizeOwner($request, $farm);
        $isFarmMember = $farm->users()->where('users.id', $user->id)->exists();

        if (! $isFarmMember || $user->role === 'farmOwner') {
            abort(404, 'Farm member not found.');
        }

        $farm->users()->updateExistingPivot($user->id, [
            'permissions' => json_encode($request->validated('permissions')),
        ]);

        return response()->json(['data' => new FarmMemberResource($farm->users()->findOrFail($user->id))]);
    }

    public function destroy(Request $request, Farm $farm, User $user, FarmDeletionService $farmDeletion): JsonResponse
    {
        $this->authorizeDirectoryAdmin($request, $farm);
        $isFarmMember = $farm->users()->where('users.id', $user->id)->exists();

        if (! $isFarmMember) {
            abort(404, 'Farm member not found.');
        }

        if (! in_array($user->role, ['farmOwner', 'farmManager', 'farmWorker'], true)) {
            abort(404, 'Farm member not found.');
        }

        if ($user->id === $request->user()->id) {
            abort(422, 'You cannot delete your own account.');
        }

        if ($user->crm_role === 'admin' || $user->is_global_crm_admin) {
            abort(422, 'CRM administrator accounts cannot be deleted from the farm directory.');
        }

        if ($user->role === 'farmOwner') {
            $ownedFarms = $user->farms()->get();

            if ($ownedFarms->isNotEmpty()) {
                $farmDeletion->deleteFarms($ownedFarms, $request->user());
            } else {
                $farmDeletion->removeMember($farm, $user, $request->user());
            }

            return response()->json(['message' => 'Farm owner and all owned farms deleted.']);
        }

        $farmDeletion->removeMember($farm, $user, $request->user());

        return response()->json(['message' => 'Farm member removed. Their account was deleted if it was not linked to another farm.']);
    }

    public function destroyUnassigned(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user()->is_global_crm_admin, 403, 'Only the central CRM administrator can delete unassigned farm accounts.');

        if (! in_array($user->role, ['farmOwner', 'farmManager', 'farmWorker'], true) || $user->farms()->exists()) {
            abort(404, 'Unassigned farm member not found.');
        }

        if ($user->id === $request->user()->id) {
            abort(422, 'You cannot delete your own account.');
        }

        if ($user->crm_role === 'admin' || $user->is_global_crm_admin) {
            abort(422, 'CRM administrator accounts cannot be deleted from the farm directory.');
        }

        DB::transaction(function () use ($request, $user): void {
            CrmAuditLog::create([
                'farm_id' => null,
                'user_id' => $request->user()->id,
                'action' => 'Permanently deleted unassigned farm member account',
                'module' => 'Directory',
                'metadata' => [
                    'deleted_user_id' => $user->id,
                    'role' => $user->role,
                ],
            ]);

            $user->tokens()->delete();
            $user->delete();
        });

        return response()->json(['message' => 'Farm member account deleted.']);
    }

    private function authorizeMember(Request $request, Farm $farm): void
    {
        $belongs = $request->user()->farms()->where('farms.id', $farm->id)->exists();

        if (! $belongs) {
            abort(403, 'You do not have access to this farm.');
        }
    }

    private function authorizeOwner(Request $request, Farm $farm): void
    {
        $isOwner = $request->user()->role === 'farmOwner'
            && $request->user()->farms()->where('farms.id', $farm->id)->exists();

        if (! $isOwner) {
            abort(403, 'Only the farm owner can manage member policies.');
        }
    }

    private function authorizeDirectoryAdmin(Request $request, Farm $farm): void
    {
        $hasFarmAccess = $request->user()->is_global_crm_admin
            || $request->user()->farms()->where('farms.id', $farm->id)->exists();
        $canManageDirectory = $request->user()->is_global_crm_admin
            || $request->user()->crm_role === 'admin'
            || ($request->user()->crm_role === null && $request->user()->role === 'farmOwner');

        if (! $hasFarmAccess || ! $canManageDirectory) {
            abort(403, 'Only CRM administrators or the farm owner can remove farm members.');
        }
    }
}
