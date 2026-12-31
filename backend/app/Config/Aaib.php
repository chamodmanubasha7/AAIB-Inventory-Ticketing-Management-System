<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Fixed vocabularies and limits used across the application.
 * Values that administrators may change live in the system_settings table instead.
 */
class Aaib extends BaseConfig
{
    public array $assetConditions = ['excellent', 'good', 'fair', 'damaged', 'unserviceable'];
    public array $assetStatuses   = ['available', 'allocated', 'under_maintenance', 'damaged', 'lost', 'disposed'];

    /** Statuses an officer may set by hand; the others are set only by workflows. */
    public array $manualAssetStatuses = ['available', 'damaged', 'lost'];

    public array $requestStatuses  = ['submitted', 'under_review', 'approved', 'rejected', 'issued', 'cancelled'];
    public array $requestOpen      = ['submitted', 'under_review', 'approved'];
    public array $requestUndecided = ['submitted', 'under_review'];
    public array $returnStatuses   = ['pending', 'further_inspection', 'approved', 'rejected'];
    public array $returnOpen       = ['pending', 'further_inspection'];
    public array $transferStatuses = ['requested', 'under_review', 'approved', 'dispatched', 'received', 'rejected', 'cancelled'];
    public array $transferOpen     = ['requested', 'under_review', 'approved', 'dispatched'];

    public array $stockTypes       = ['receive', 'issue', 'adjust_in', 'adjust_out', 'transfer_out', 'transfer_in'];
    public array $stockStatuses    = ['pending', 'approved', 'rejected'];
    public array $purchaseStatuses = ['ordered', 'partially_received', 'received', 'cancelled'];

    public array $ticketPriorities = ['low', 'medium', 'high', 'critical'];
    public array $ticketStatuses   = ['submitted', 'under_review', 'assigned', 'in_progress', 'pending', 'resolved', 'closed', 'rejected', 'reopened'];
    /** What a pending ticket can wait for */
    public array $ticketWaiting    = ['information' => 'Information from the requester', 'approval' => 'Approval', 'spare_parts' => 'Spare parts', 'other' => 'Something else'];
    public array $ticketOpen       = ['submitted', 'under_review', 'assigned', 'in_progress', 'pending', 'reopened'];

    public array $maintenanceTypes    = ['preventive', 'corrective', 'emergency', 'inspection'];
    public array $maintenanceStatuses = ['requested', 'scheduled', 'in_progress', 'pending', 'on_hold', 'awaiting_approval', 'completed', 'cancelled'];
    public array $maintenanceOpen     = ['requested', 'scheduled', 'in_progress', 'pending', 'on_hold', 'awaiting_approval'];
    /** Work has begun and the asset is out of use until the report is verified */
    public array $maintenanceStarted  = ['in_progress', 'pending', 'on_hold', 'awaiting_approval'];
    public array $maintenanceResults  = ['repaired', 'serviced', 'no_fault_found', 'not_repairable'];
    public array $maintenanceRequestStatuses = ['submitted', 'under_review', 'approved', 'rejected', 'scheduled', 'in_progress', 'completed', 'cancelled'];
    public array $maintenanceRequestOpen     = ['submitted', 'under_review', 'approved', 'scheduled', 'in_progress'];
    public array $workOrderStatuses  = ['created', 'approved', 'assigned', 'in_progress', 'on_hold', 'completed', 'cancelled'];
    public array $scheduleStatuses   = ['active', 'paused', 'completed', 'cancelled'];
    public array $recurrences        = ['once' => 'Once', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'half_yearly' => 'Half-yearly', 'yearly' => 'Yearly', 'custom' => 'Custom number of days'];
    public array $inspectionOutcomes = ['pass', 'fail', 'requires_attention', 'not_applicable'];
    public array $expenseCategories  = ['spare_parts' => 'Spare parts bought directly', 'labour' => 'Labour', 'external_service' => 'External service charges', 'transport' => 'Transport', 'other' => 'Other'];

    /** Configurable examples, not mandatory AAIB inspection standards: name => [category code, questions] */
    public array $exampleChecklists = [
        'Computer inspection (example)' => ['COM', ['Power and startup condition', 'Monitor condition', 'Keyboard and mouse condition', 'Operating system functionality', 'Network connectivity', 'Storage health', 'Cooling and ventilation', 'Physical damage inspection']],
        'Vehicle inspection (example)'  => ['VEH', ['Engine condition', 'Tire condition', 'Brake inspection', 'Lighting system', 'Battery condition', 'General vehicle condition']],
    ];

    /** Upload rules: extension => MIME types accepted for it. */
    public array $imageTypes = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
    ];
    public array $documentTypes = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/x-ole-storage', 'application/CDFV2'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls'  => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'txt'  => ['text/plain'],
    ];
    public int $maxImageBytes    = 5 * 1024 * 1024;
    public int $maxDocumentBytes = 10 * 1024 * 1024;
    public int $maxImageEdge     = 1600;
}
