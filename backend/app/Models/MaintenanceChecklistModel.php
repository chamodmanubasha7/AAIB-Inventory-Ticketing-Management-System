<?php

namespace App\Models;

/** Checklist templates. */
class MaintenanceChecklistModel extends BaseModel
{
    protected $table         = 'maintenance_checklist_templates';
    protected $allowedFields = ['name', 'is_active']; // written through InspectionService

    protected array $sortable = ['name' => 'maintenance_checklist_templates.name'];

    protected string $defaultSort = 'maintenance_checklist_templates.is_active DESC, maintenance_checklist_templates.name ASC';

    public function search(array $f): static
    {
        return $this->select('maintenance_checklist_templates.*, c.name category_name, (SELECT COUNT(*) FROM maintenance_checklist_items i WHERE i.template_id = maintenance_checklist_templates.id) questions, (SELECT COUNT(*) FROM maintenance_inspections n WHERE n.template_id = maintenance_checklist_templates.id) used', false)
            ->join('categories c', 'c.id = maintenance_checklist_templates.category_id', 'left')->matching($f['q'] ?? '', ['maintenance_checklist_templates.name'])
            ->exact($f, ['category_id' => 'maintenance_checklist_templates.category_id', 'active' => 'maintenance_checklist_templates.is_active'])->sorted($f);
    }

    public function items(int $id): array
    {
        return $this->db->table('maintenance_checklist_items')->where('template_id', $id)->orderBy('position')->get()->getResultArray();
    }
}
