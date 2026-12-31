<?php

namespace App\Controllers\Api;

use App\Models\MaintenanceModel;

/** Completion reports: sent by the technician, verified by an officer, corrected with a reason. */
class MaintenanceReportController extends BaseController
{
    private function record(int $id): array
    {
        $m = $this->must(model(MaintenanceModel::class)->find($id));
        $this->must(service('maintenance')->canView($m));

        return $m;
    }

    private const TEXTS = [
        'diagnosis'          => ['Diagnosis', 'permit_empty|max_length[5000]'],
        'work_performed'     => ['Work performed', 'required|max_length[5000]'],
        'labour_details'     => ['Labour details', 'permit_empty|max_length[1000]'],
        'inspection_details' => ['Inspection results and notes', 'permit_empty|max_length[5000]'],
        'recommendations'    => ['Recommendations', 'permit_empty|max_length[5000]'],
    ];

    public function submit(int $id)
    {
        $this->record($id);
        $data = $this->check(self::TEXTS + [
            'result'            => ['Result', 'required|in_list[' . implode(',', config('Aaib')->maintenanceResults) . ']'],
            'condition_after'   => ['Condition after the work', 'required|in_list[' . implode(',', config('Aaib')->assetConditions) . ']'],
            'next_service_date' => ['Next maintenance date', 'permit_empty|valid_date[Y-m-d]'],
        ]);

        return $this->act(fn () => service('maintenance')->submitReport($id, $data, $this->uploads('files')), 'Report sent. The job is completed when it has been verified.');
    }

    /** Approves the report and completes the job. */
    public function complete(int $id)
    {
        return $this->decide($id, true);
    }

    public function giveBack(int $id)
    {
        return $this->decide($id, false);
    }

    private function decide(int $id, bool $approve)
    {
        $this->record($id);

        return $this->act(fn () => service('maintenance')->review($id, $approve, mb_substr($this->post('note'), 0, 500)), $approve ? 'Report approved. The job is completed and the asset is updated.' : 'Report returned to the technician.');
    }

    public function correct(int $id)
    {
        $this->record($id);
        $data = $this->check(self::TEXTS);

        return $this->act(fn () => service('maintenance')->correct($id, $data, mb_substr($this->post('reason'), 0, 500)), 'Report corrected. The earlier version stays in the history.');
    }
}
