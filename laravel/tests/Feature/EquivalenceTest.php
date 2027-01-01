<?php
namespace Tests\Feature;
use App\Models\Identity;
use App\Models\Membership;
use App\Models\SchoolClass;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class EquivalenceTest extends TestCase {
 use RefreshDatabase;
 public function test_laravel_health(): void { $this->get('/laravel-health')->assertOk()->assertJson(['status'=>'ok','runtime'=>'laravel']); }
 public function test_api_health(): void { $this->getJson('/api/v1/health')->assertOk()->assertJson(['status'=>'ok','api'=>'v1','runtime'=>'laravel']); }
 public function test_blade_layout_preserves_local_assets_and_pwa(): void {
  $html=view('layouts.app',['title'=>'Oggi','body'=>'<p>Contenuto</p>','shell'=>'','user'=>null,'bodyClass'=>'public-page','version'=>'0.8.0'])->render();
  $this->assertStringContainsString('public/assets/vendor/bootstrap/css/bootstrap.min.css?v=0.8.0',$html);
  $this->assertStringContainsString('?route=manifest',$html);
  $this->assertStringNotContainsString('https://cdn',$html);
 }
 public function test_eloquent_identity_and_tenant_scope(): void {
  $identity=Identity::create(['email'=>'docente@test.local','password_hash'=>password_hash('Password2026!',PASSWORD_DEFAULT),'name'=>'Docente Test','status'=>'active','created_at'=>now()]);
  $this->assertTrue(password_verify('Password2026!',$identity->getAuthPassword()));
  Membership::create(['identity_id'=>$identity->id,'tenant_id'=>1,'campus_id'=>0,'role'=>'teacher','status'=>'active']);
  Membership::create(['identity_id'=>$identity->id,'tenant_id'=>2,'campus_id'=>0,'role'=>'parent','status'=>'active']);
  app(TenantContext::class)->set(1);
  $this->assertSame(1,Membership::count());
  $this->assertSame(2,Membership::withoutGlobalScope('tenant')->count());
  $this->assertSame('classes',(new SchoolClass)->getTable());
 }
}
