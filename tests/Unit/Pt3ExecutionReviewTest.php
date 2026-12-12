<?php

namespace Tests\Unit;

use App\Models\BoqItem;
use App\Models\Designator;
use App\Models\Evidence;
use App\View\Pt3ExecutionReview;
use Tests\TestCase;

class Pt3ExecutionReviewTest extends TestCase
{
    public function test_poles_and_odps_have_the_expected_slots_per_unit(): void
    {
        $review = new Pt3ExecutionReview(collect());
        $single = $review->installation($this->boq('TIANG', 1), 1);
        $this->assertSame(3, $single['total']);
        $this->assertSame(['before', 'progress', 'after'], $single['units'][1]->keys()->all());

        $tenPoles = $review->installation($this->boq('TIANG', 10), 1);
        $this->assertSame(14, $tenPoles['total']);
        $this->assertCount(3, $tenPoles['units'][1]);
        $this->assertCount(1, $tenPoles['units'][2]);
        $this->assertCount(3, $tenPoles['units'][10]);

        $odps = $review->installation($this->boq(' odp ', 16), 2);
        $this->assertSame(48, $odps['total']);
        $this->assertCount(1, $odps['units']);
        $this->assertCount(3, $odps['units'][16]);
    }

    public function test_installation_needs_explicit_slot_mapping_and_matches_the_boq_item(): void
    {
        $files = collect([$this->file(10), $this->file(11, 9), $this->file(12)]);
        $review = new Pt3ExecutionReview($files, [
            'installation_slots' => [7 => [1 => ['before' => [10, 11]], 2 => ['after' => [10, 11]]]],
        ]);

        $odps = $review->installation($this->boq('ODP', 2), 1);
        $this->assertSame(1, $odps['received']);
        $this->assertSame(1, $odps['approved']);
        $this->assertSame([10], $odps['units'][1]['before']['files']->keys()->all());
        $this->assertSame([12], $odps['history']->keys()->all());
    }

    public function test_labeling_requires_an_explicit_decision_and_keeps_unmapped_evidence_in_history(): void
    {
        $files = collect([$this->file(10), $this->file(11, 9)]);
        $boq = collect([$this->boq('ODP', 2)]);
        $waiting = new Pt3ExecutionReview($files);
        $none = new Pt3ExecutionReview($files, ['labeling' => ['decision' => 'not_required']]);
        $selected = new Pt3ExecutionReview($files, ['labeling' => ['decision' => 'selected', 'items' => [7 => [10, 11], 9 => [11]]]]);

        $this->assertFalse($waiting->labeling($boq)['notRequired']);
        $this->assertTrue($none->labeling($boq)['notRequired']);
        $this->assertEmpty($none->labeling($boq)['groups']);
        $labeling = $selected->labeling($boq);
        $this->assertSame([7], $labeling['groups']->keys()->all());
        $this->assertSame([10], $labeling['groups'][7]['files']->keys()->all());
        $this->assertSame([9], $labeling['history']->keys()->all());
    }

    public function test_stepper_withholds_checks_for_unreviewed_evidence_after_the_lop_advances(): void
    {
        $files = collect([
            (object) ['stage' => 'material_delivery', 'evidence_type' => 'material_delivery', 'status' => 'approved'],
            (object) ['stage' => 'instalasi', 'evidence_type' => 'progress_boq', 'status' => 'pending'],
            (object) ['stage' => 'pengukuran', 'evidence_type' => 'otdr', 'status' => 'rejected'],
            (object) ['stage' => 'finishing', 'evidence_type' => 'final_boq', 'status' => 'pending'],
        ]);
        $states = Pt3ExecutionReview::stepperStates($files, 'fi_ogp_golive', false);

        $this->assertSame('incomplete', $states['persiapan_instalasi']);
        $this->assertSame('pending', $states['instalasi']);
        $this->assertSame('rejected', $states['pengukuran']);
        $this->assertSame('pending', $states['finishing']);
        $this->assertSame('approved', $states['fi_ogp_golive']);
        $this->assertSame('incomplete', $states['golive']);

        $files->each(fn ($file) => $file->status = 'approved');
        $states = Pt3ExecutionReview::stepperStates($files, 'fi_ogp_golive', false);
        $this->assertSame('approved', $states['instalasi']);
        $this->assertSame('approved', $states['pengukuran']);
        $this->assertSame('approved', $states['finishing']);
    }

    private function boq(string $category, int $volume): BoqItem
    {
        return (new BoqItem)->forceFill(['id_boq' => 7, 'quantity_plan' => $volume])
            ->setRelation('designatorData', new Designator(['progress_category' => $category]));
    }

    private function file(int $id, int $boq = 7): Evidence
    {
        return (new Evidence)->forceFill([
            'id_evidence' => $id, 'boq_item_id' => $boq, 'stage' => 'instalasi',
            'evidence_type' => 'progress_boq', 'status' => 'approved',
        ]);
    }
}
