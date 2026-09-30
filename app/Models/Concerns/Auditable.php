<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

/**
 * Writes an audit log entry when the model is created, updated or deleted.
 *
 * A model can define:
 * - protected array $auditExclude: attributes left out of the log (and an update touching only these is not logged)
 * - protected array $auditEvents: which of created / updated / deleted to log (default all three)
 * - auditLabel(): the record's name in the log
 * - auditEvent(string $event): rename an event, e.g. an update that cancels a sale
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            static::$event(fn ($model) => $model->writeAudit($event));
        }
    }

    public function auditLabel(): string
    {
        return (string) ($this->name ?? $this->transaction_code ?? ('#' . $this->getKey()));
    }

    protected function auditEvent(string $event): string
    {
        return $event;
    }

    protected function writeAudit(string $event): void
    {
        $events = property_exists($this, 'auditEvents') ? $this->auditEvents : ['created', 'updated', 'deleted'];
        if (!in_array($event, $events, true)) {
            return;
        }

        $hidden = array_merge(['password', 'remember_token', 'created_at', 'updated_at'], property_exists($this, 'auditExclude') ? $this->auditExclude : []);
        $old = null;
        $new = null;

        if ($event === 'created') {
            $new = array_diff_key($this->attributesToArrayForAudit(), array_flip($hidden));
        } elseif ($event === 'deleted') {
            $old = array_diff_key($this->attributesToArrayForAudit(), array_flip($hidden));
        } else {
            $changed = array_diff_key($this->getChanges(), array_flip($hidden));
            foreach (array_keys($changed) as $key) {
                $old[$key] = $this->getOriginal($key);
                $new[$key] = $this->getAttribute($key);
            }
            // A password change is worth knowing about, its value never
            if (array_key_exists('password', $this->getChanges())) {
                $old['password'] = '••••••';
                $new['password'] = '(diubah)';
            }
            if (!$new) {
                return;
            }
        }

        $event = $this->auditEvent($event);
        $subject = AuditLog::SUBJECTS[static::class] ?? class_basename(static::class);
        $verb = [
            'created' => 'Menambah',
            'updated' => 'Mengubah',
            'deleted' => 'Menghapus',
            'cancelled' => 'Membatalkan',
        ][$event] ?? ucfirst($event);

        AuditLog::record($event, "{$verb} {$subject} \"{$this->auditLabel()}\"", $this, $old, $new);
    }

    /** Raw column values: casts applied, but no appended accessors or relations. */
    private function attributesToArrayForAudit(): array
    {
        $values = [];
        foreach (array_keys($this->getAttributes()) as $key) {
            $values[$key] = $this->getAttribute($key);
        }
        return $values;
    }
}
