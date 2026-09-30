<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuidePageTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_guide_shows_the_features_of_each_role(): void
    {
        $users = [
            'kasir' => User::where('role', 'kasir')->where('approval_status', 'approved')->first(),
            'admin' => User::where('role', 'admin')->where('approval_status', 'approved')->first(),
            'superadmin' => User::where('role', 'superadmin')->first(),
        ];

        foreach ($users as $role => $user) {
            $this->app['auth']->forgetGuards();
            $r = $this->actingAs($user)->get('/panduan');
            $html = $r->getContent();
            $this->check("[$role] guide page opens", $r->getStatusCode() === 200, $this->describe($r));
            $this->check("[$role] guide linked in the sidebar", str_contains($html, route('guide.index')));
            $this->check("[$role] cashier guide", str_contains($html, 'id="kasir"'));
            $this->check("[$role] items guide only for admins", str_contains($html, 'id="barang"') === ($role !== 'kasir'));
            $this->check("[$role] reports guide only for super admin", str_contains($html, 'id="laporan"') === ($role === 'superadmin'));
        }

        $this->assertChecksPassed();
    }
}
