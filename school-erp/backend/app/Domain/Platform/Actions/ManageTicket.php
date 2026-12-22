<?php

declare(strict_types=1);

namespace App\Domain\Platform\Actions;

use App\Domain\Platform\Models\SupportTicket;
use App\Models\User;
use App\Support\Audit\AuditLogger;

final class ManageTicket
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{subject: string, body: string, severity?: string} $data */
    public function open(User $user, array $data): SupportTicket
    {
        $ticket = SupportTicket::query()->create($data + ['raised_by_user_id' => $user->id]);
        $this->audit->record('support_ticket.opened', $ticket, after: ['subject' => $data['subject']]);

        return $ticket;
    }

    /** @param array{status?: string, severity?: string, resolution_note?: string|null} $data */
    public function update(int $ticketId, array $data): SupportTicket
    {
        $ticket = SupportTicket::acrossSchools()->findOrFail($ticketId);
        $ticket->fill($data);

        if ($ticket->isDirty('status')) {
            $ticket->resolved_at = in_array($ticket->status, ['resolved', 'closed'], true) ? ($ticket->resolved_at ?? now()->toImmutable()) : null;
        }

        $changed = array_intersect_key($ticket->getDirty(), ['status' => 1, 'severity' => 1]);
        $before = array_intersect_key($ticket->getRawOriginal(), $changed);
        $ticket->save();

        if ($changed !== []) {
            $this->audit->record('support_ticket.updated', $ticket, $before, $changed, schoolId: $ticket->school_id);
        }

        return $ticket;
    }
}
