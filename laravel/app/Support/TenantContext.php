<?php
namespace App\Support;
final class TenantContext {
 private ?int $tenantId=null;
 public function set(?int $tenantId): void { $this->tenantId=$tenantId; }
 public function id(): ?int { return $this->tenantId; }
 public function requireId(): int { if($this->tenantId===null) throw new \RuntimeException('Contesto tenant mancante.'); return $this->tenantId; }
 public function clear(): void { $this->tenantId=null; }
}
