<?php

namespace App\Models;

use App\Models\Concerns\SeesTickets;

class TicketModel extends BaseModel
{
    use SeesTickets;

    protected $table         = 'tickets';
    protected $allowedFields = ['subject']; // written through TicketService

    protected array $sortable = ['no' => 'tickets.id', 'subject' => 'tickets.subject', 'priority' => 'tickets.priority', 'status' => 'tickets.status', 'due' => 'tickets.due_at', 'created' => 'tickets.created_at', 'updated' => 'tickets.updated_at'];

    protected string $defaultSort = 'tickets.id DESC';

    /** Tickets created within this many days count as new. */
    public const NEW_DAYS = 7;

    public function detailed(): static
    {
        return $this->select('tickets.*, c.name category_name, u.full_name requester_name, u.employee_no requester_no, u.email requester_email, u.phone requester_phone, b.name branch_name, d.name department_name, t.full_name technician_name,
                a.asset_code, a.name asset_name, a.model asset_model, a.serial_number asset_serial, a.status asset_status, a.asset_condition, a.warranty_expiry, f.id feedback_id, f.rating, f.scale, f.comment feedback, f.created_at feedback_at')
            ->join('ticket_categories c', 'c.id = tickets.category_id')->join('users u', 'u.id = tickets.requester_id')->join('branches b', 'b.id = tickets.branch_id')
            ->join('departments d', 'd.id = tickets.department_id', 'left')->join('assets a', 'a.id = tickets.asset_id', 'left')->join('users t', 't.id = tickets.technician_id', 'left')
            ->join('ticket_feedback f', 'f.active_ticket_id = tickets.id', 'left');
    }

    public function search(array $f): static
    {
        $this->detailed()->visible();
        $open = config('Aaib')->ticketOpen;
        match ($f['view'] ?? '') {
            'mine'       => $this->where('tickets.requester_id', (int) service('auth')->id()),
            'assigned'   => $this->where('tickets.technician_id', (int) service('auth')->id()),
            'unassigned' => $this->where('tickets.technician_id', null)->whereIn('tickets.status', $open),
            'overdue'    => $this->where('tickets.due_at <', date('Y-m-d H:i:s'))->whereIn('tickets.status', $open),
            'new'        => $this->where('tickets.created_at >=', self::newSince()),
            default      => null,
        };
        $this->state($f['status'] ?? '', 'tickets.status', $open);
        if (($q = $f['q'] ?? '') !== '') {
            $this->groupStart();
            foreach (['tickets.ticket_no', 'tickets.subject', 'u.full_name', 'u.employee_no', 't.full_name', 't.employee_no', 'a.asset_code', 'a.name'] as $c) {
                $this->orLike($c, $q);
            }
            if (ctype_digit($q)) {
                $this->orWhere('tickets.id', (int) $q);
            }
            $this->groupEnd();
        }
        foreach (['due_from' => ['>=', ' 00:00:00'], 'due_to' => ['<=', ' 23:59:59']] as $key => [$op, $time]) {
            if (is_date($f[$key] ?? '')) {
                $this->where("tickets.due_at {$op}", $f[$key] . $time);
            }
        }

        return $this->exact($f, ['priority' => 'tickets.priority', 'category_id' => 'tickets.category_id', 'branch_id' => 'tickets.branch_id', 'department_id' => 'tickets.department_id', 'technician_id' => 'tickets.technician_id', 'asset_id' => 'tickets.asset_id'])
            ->period($f, 'tickets.created_at')->sorted($f);
    }

    public static function newSince(): string
    {
        return date('Y-m-d H:i:s', strtotime('-' . self::NEW_DAYS . ' days'));
    }

    /** Other tickets about the same equipment that the user may see. */
    public function ofAsset(int $assetId, int $except = 0): array
    {
        return $this->detailed()->visible()->where('tickets.asset_id', $assetId)->where('tickets.id !=', $except)->orderBy('tickets.id', 'DESC')->findAll(10);
    }
}
