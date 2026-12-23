<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class AccessSeeder extends Seeder
{
    private const PERMISSIONS = [
        'admin.access' => 'Open the admin area', 'curriculum.manage' => 'Manage curricula, levels and courses', 'content.edit' => 'Write and edit lessons and content', 'content.review' => 'Review and approve content',
        'content.publish' => 'Publish and archive content', 'audio.manage' => 'Manage the audio library', 'tests.manage' => 'Manage questions and tests', 'import.run' => 'Import and export files',
        'blog.manage' => 'Manage the blog', 'announcements.manage' => 'Manage announcements', 'users.manage' => 'Manage users', 'roles.manage' => 'Assign roles and permissions', 'billing.view' => 'See payments and subscriptions',
        'billing.manage' => 'Approve, refund and grant plans', 'coupons.manage' => 'Manage coupons', 'reports.view' => 'See reports', 'settings.manage' => 'Change system settings and pages', 'logs.view' => 'See the activity log',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $name => $label) {
            Permission::firstOrCreate(['name' => $name], ['label' => $label]);
        }
        $roles = [
            'student' => ['Student', []],
            'instructor' => ['Instructor', ['admin.access', 'content.edit', 'content.review', 'reports.view']],
            'content_editor' => ['Content editor', ['admin.access', 'content.edit', 'audio.manage', 'tests.manage', 'import.run', 'blog.manage']],
            'admin' => ['Admin', array_values(array_diff(array_keys(self::PERMISSIONS), ['roles.manage']))],
            'super_admin' => ['Super admin', array_keys(self::PERMISSIONS)],
        ];
        foreach ($roles as $name => [$label, $permissions]) {
            $role = Role::firstOrCreate(['name' => $name], ['label' => $label]);
            if ($role->wasRecentlyCreated || $name === 'super_admin') {
                $role->permissions()->sync(Permission::whereIn('name', $permissions)->pluck('id'));
            }
        }
    }
}
