<?php
namespace Tests\Feature;
use Tests\TestCase;
class EquivalenceTest extends TestCase { public function test_laravel_health(): void { $this->get('/laravel-health')->assertOk()->assertJson(['status'=>'ok','runtime'=>'laravel']); } public function test_api_health(): void { $this->getJson('/api/v1/health')->assertOk()->assertJson(['status'=>'ok','api'=>'v1']); } }
