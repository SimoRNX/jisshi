<?php
namespace Tests\Unit;
use App\Support\TenantContext;
use PHPUnit\Framework\TestCase;
class TenantContextTest extends TestCase { public function test_requires_explicit_tenant(): void { $c=new TenantContext; $this->expectException(\RuntimeException::class); $c->requireId(); } public function test_stores_tenant(): void { $c=new TenantContext; $c->set(42); $this->assertSame(42,$c->requireId()); } }
