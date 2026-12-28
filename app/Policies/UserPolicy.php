<?php
namespace App\Policies;
use App\Models\User;
class UserPolicy {
 public function viewAny(User $u): bool { return $u->hasPermission('accounts.view'); }
 public function view(User $u, User $t): bool { return $u->id===$t->id || $u->hasPermission('accounts.view'); }
 public function create(User $u): bool { return $u->isSuperAdmin() || $u->hasPermission('accounts.create_student_doctor'); }
 public function disable(User $u, User $t): bool { return $u->id!==$t->id && $u->hasPermission('accounts.disable') && ($u->isSuperAdmin() || in_array($t->user_type,['student','doctor'],true)); }
 public function resetPassword(User $u, User $t): bool { return $u->hasPermission('accounts.reset_password') && ($u->isSuperAdmin() || in_array($t->user_type,['student','doctor'],true)); }
 public function delete(User $u, User $t): bool { return $u->isSuperAdmin() && $u->id!==$t->id; }
}
