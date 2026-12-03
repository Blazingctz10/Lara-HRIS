<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItMaintenanceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_maintenance_can_access_technical_pages_but_is_blocked_from_sensitive_hr_and_backup(): void
    {
        $superAdmin = User::factory()->create([
            'email' => 'admin@bprbandaraya.com',
            'role' => 'super_admin',
        ]);

        $itMaintenance = User::factory()->create([
            'email' => 'it.ops@bprbandaraya.com',
            'role' => 'it_maintenance',
        ]);

        // Login via /login harus mengarahkan it_maintenance ke /admin (bukan /portal)
        $this->post('/login', [
            'email' => 'it.ops@bprbandaraya.com',
            'password' => 'password',
        ])->assertRedirect('/admin');

        $this->actingAs($itMaintenance);

        // Boleh diakses untuk pemeliharaan teknis
        $this->get('/admin')->assertOk();
        $this->get('/admin/users')->assertOk();
        $this->get('/admin/system-logs')->assertOk();
        $this->get('/admin/login-logs')->assertOk();
        $this->get('/admin/branches')->assertOk();

        // Diblokir total dari data sensitif & backup
        $this->get('/admin/backup-data')->assertForbidden();
        $this->get('/admin/payrolls')->assertForbidden();
        $this->get('/admin/employees')->assertForbidden();
        $this->get('/admin/leave-requests')->assertForbidden();
        $this->get('/admin/overtimes')->assertForbidden();
        $this->get('/admin/warning-letters')->assertForbidden();
        $this->get('/admin/career-movements')->assertForbidden();
        $this->get('/admin/job-applicants')->assertForbidden();
        $this->get('/admin/import-data')->assertForbidden();

        // Anti-privilege-escalation: tidak boleh edit/hapus akun super_admin
        $this->assertFalse(UserResource::canEdit($superAdmin));
        $this->assertFalse(UserResource::canDelete($superAdmin));
    }
}
