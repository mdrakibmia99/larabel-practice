<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProfileController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->safe()->except(['avatar', 'password_confirmation']);
        $oldDisk = $user->avatar_disk;
        $oldPath = $user->avatar_path;
        $newDisk = null;
        $newPath = null;

        if ($request->hasFile('avatar')) {
            $newDisk = config('filesystems.default');
            $file = $request->file('avatar');
            $newPath = Storage::disk($newDisk)->putFileAs(
                'avatars',
                $file,
                Str::uuid().'.'.($file->guessExtension() ?: 'bin'),
            );
            $data['avatar_disk'] = $newDisk;
            $data['avatar_path'] = $newPath;
        }

        try {
            $user->update($data);
        } catch (Throwable $exception) {
            if ($newDisk && $newPath) {
                Storage::disk($newDisk)->delete($newPath);
            }

            throw $exception;
        }

        if ($newPath && $oldDisk && $oldPath) {
            Storage::disk($oldDisk)->delete($oldPath);
        }

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully.',
            'data' => new UserResource($user->refresh()),
        ]);
    }
}
