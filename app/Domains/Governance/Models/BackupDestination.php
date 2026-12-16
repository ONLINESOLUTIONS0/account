<?php

declare(strict_types=1);

namespace App\Domains\Governance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupDestination extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['credentials_encrypted'];

    protected function casts(): array
    {
        return [
            'retention_count' => 'integer',
            'is_encrypted' => 'boolean',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    public function backups(): HasMany
    {
        return $this->hasMany(DatabaseBackup::class, 'destination_id');
    }
}
