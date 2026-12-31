<?php

namespace App\Controllers\Api;

use App\Models\TicketSlaModel;
use App\Models\TicketTransitionModel;

/** Targets, working hours, general ticket rules and the workflow. */
class TicketSlaController extends BaseController
{
    private const RULES = ['sla_calendar', 'sla_days', 'sla_start', 'sla_end', 'sla_holidays', 'ticket_reminder_hours', 'ticket_reopen_days', 'ticket_feedback_scale'];

    private const TIME = 'permit_empty|valid_date[H:i]';

    public function index()
    {
        $view = $this->request->getGet('view') === 'workflow' ? 'workflow' : '';

        return $this->ok(['view' => $view] + ($view ? ['steps' => model(TicketTransitionModel::class)->ordered()] : ['policies' => model(TicketSlaModel::class)->byPriority(), 'rules' => array_combine(self::RULES, array_map('setting', self::RULES))]));
    }

    public function savePolicies()
    {
        $rules = [];
        foreach (config('Aaib')->ticketPriorities as $p) {
            $rules["description_{$p}"] = [label($p) . ': meaning', 'required|max_length[255]'];
            $rules["response_{$p}"]    = [label($p) . ': response target', 'permit_empty|decimal'];
            $rules["resolution_{$p}"]  = [label($p) . ': resolution target', 'permit_empty|decimal'];
        }
        $in  = $this->check($rules);
        $set = [];
        foreach (config('Aaib')->ticketPriorities as $p) {
            $set[$p] = ['description' => $in["description_{$p}"], 'response_hours' => $in["response_{$p}"], 'resolution_hours' => $in["resolution_{$p}"]];
        }

        return $this->act(static fn () => service('sla')->savePolicies($set), 'Targets saved. They apply to new tickets.');
    }

    public function saveRules()
    {
        $in = $this->check([
            'sla_calendar'          => ['Time that counts', 'required|in_list[always,working]'],
            'sla_start'             => ['Start of work', self::TIME],
            'sla_end'               => ['End of work', self::TIME],
            'sla_holidays'          => ['Holidays', 'permit_empty|max_length[4000]'],
            'ticket_reminder_hours' => ['Reminder', 'required|is_natural_no_zero|less_than_equal_to[720]'],
            'ticket_reopen_days'    => ['Reopening period', 'required|is_natural|less_than_equal_to[365]'],
            'ticket_feedback_scale' => ['Rating scale', 'required|in_list[3,5,10]'],
        ]);
        $days           = array_filter((array) ($this->body('sla_days') ?? []), static fn ($d) => is_string($d) && preg_match('/^[1-7]$/', $d));
        $in['sla_days'] = implode(',', array_unique($days));

        return $this->act(static fn () => service('sla')->saveRules(array_map('strval', $in)), 'Rules saved.');
    }

    public function saveWorkflow()
    {
        return $this->act(fn () => service('ticketWorkflow')->save((array) $this->body('step')), 'Workflow saved.');
    }

    public function addStep()
    {
        return $this->act(fn () => service('ticketWorkflow')->add($this->post('from_status'), $this->post('to_status'), $this->post('who')), 'Step added.');
    }
}
