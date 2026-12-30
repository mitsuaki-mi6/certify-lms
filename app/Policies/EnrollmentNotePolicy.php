<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\EnrollmentNote;
use App\Models\User;

/**
 * 受講生メモ（enrollment_notes）の認可ルール。
 *
 * - student: 閲覧・追加・編集・削除すべて拒否
 * - coach: 担当資格の受講登録に対して閲覧・追加可 / 自分が作成したメモのみ編集・削除可
 * - admin: 任意の受講登録に対して閲覧・追加・編集・削除可
 * - 親 Enrollment が論理削除されている場合（または存在しない場合）はすべて拒否
 */
class EnrollmentNotePolicy
{
    /**
     * 受講登録配下のメモ一覧閲覧可否。
     */
    public function viewAny(User $user, Enrollment $enrollment): bool
    {
        if ($this->isEnrollmentTrashed($enrollment)) {
            return false;
        }

        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Coach => $this->isAssignedCoach($user, $enrollment),
            default => false,
        };
    }

    /**
     * メモ追加可否（POST /enrollments/{enrollment}/notes）。
     */
    public function create(User $user, Enrollment $enrollment): bool
    {
        if ($this->isEnrollmentTrashed($enrollment)) {
            return false;
        }

        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Coach => $this->isAssignedCoach($user, $enrollment),
            default => false,
        };
    }

    /**
     * メモ編集画面表示・更新可否（GET /edit, PATCH）。
     */
    public function update(User $user, EnrollmentNote $note): bool
    {
        $enrollment = $note->enrollment;
        if ($enrollment === null || $this->isEnrollmentTrashed($enrollment)) {
            return false;
        }

        if ($user->role === UserRole::Admin) {
            return true;
        }

        if ($user->role !== UserRole::Coach) {
            return false;
        }

        return $note->author_id === $user->id
            && $this->isAssignedCoach($user, $enrollment);
    }

    /**
     * メモ削除可否（DELETE）。
     */
    public function delete(User $user, EnrollmentNote $note): bool
    {
        $enrollment = $note->enrollment;
        if ($enrollment === null || $this->isEnrollmentTrashed($enrollment)) {
            return false;
        }

        if ($user->role === UserRole::Admin) {
            return true;
        }

        if ($user->role !== UserRole::Coach) {
            return false;
        }

        return $note->author_id === $user->id
            && $this->isAssignedCoach($user, $enrollment);
    }

    private function isAssignedCoach(User $user, Enrollment $enrollment): bool
    {
        $certificationId = $enrollment->certification_id;
        if ($certificationId === null) {
            return false;
        }

        if (method_exists($user, 'coachingCertificationIds')) {
            return in_array($certificationId, $user->coachingCertificationIds(), true);
        }

        return $enrollment->certification?->coaches->contains('id', $user->id) ?? false;
    }

    private function isEnrollmentTrashed(Enrollment $enrollment): bool
    {
        return method_exists($enrollment, 'trashed') && $enrollment->trashed();
    }
}
