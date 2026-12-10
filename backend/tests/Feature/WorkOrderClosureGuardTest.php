<?php

namespace Tests\Feature;

use App\Domain\Inventory\Services\InventoryService;
use App\Domain\Tire\Models\Tire;
use App\Domain\Tire\Services\TireService;
use App\Domain\WorkOrder\Models\WorkOrderPlannedPart;
use Illuminate\Support\Str;
use App\Domain\WorkOrder\Models\WorkOrder;
use Tests\TestCase;

/**
 * G-17/G-35: Work Order closure guard against dangling parts and Tire activity.
 */
class WorkOrderClosureGuardTest extends TestCase
{
    private function fullPermissions(): array
    {
        return [
            'work_order.view', 'work_order.create', 'work_order.update', 'work_order.submit',
            'work_order.approve', 'work_order.assign', 'work_order.schedule', 'work_order.start',
            'work_order.pause', 'work_order.complete', 'work_order.close', 'work_order.cancel',
            'maintenance_job.manage', 'inventory.reserve', 'inventory.issue', 'inventory.return',
            'tire.view', 'tire.manage', 'tire.install', 'tire.rotate', 'tire.inspect', 'tire.remove', 'tire.scrap',
        ];
    }

    private function driveToInProgress(string $woId, array $headers): void
    {
        $this->postJson("/api/v1/app/work-orders/{$woId}/submit", [], $headers)->assertOk();
        $this->postJson("/api/v1/app/work-orders/{$woId}/approve", [], $headers)->assertOk();
        $this->postJson("/api/v1/app/work-orders/{$woId}/assign", [], $headers)->assertOk();
        $this->postJson("/api/v1/app/work-orders/{$woId}/schedule", [], $headers)->assertOk();
        $this->withApprovedWorkspace($woId);
        $this->postJson("/api/v1/app/work-orders/{$woId}/start", [], $headers)->assertOk();
    }

    private function driveToQcPending(string $woId, array $headers): void
    {
        $this->driveToInProgress($woId, $headers);
        $this->postJson("/api/v1/app/work-orders/{$woId}/submit-to-qc", [], $headers)->assertOk();
    }

    private function setUp2(): array
    {
        $tenant = $this->makeTenant(['code' => 'WOG-'.Str::random(4)]);
        $this->grantModule($tenant, 'VEHICLE');
        $this->grantModule($tenant, 'MAINTENANCE');
        $this->grantModule($tenant, 'WORKSHOP');
        $this->grantModule($tenant, 'WORK_ORDER');
        $this->grantModule($tenant, 'INVENTORY');
        $this->grantModule($tenant, 'TIRE');
        $branch = $this->makeBranch($tenant);
        $workshop = $this->makeWorkshop($tenant, $branch);
        $warehouse = $this->makeWarehouse($tenant, $branch, $workshop);
        $category = $this->makeVehicleCategory();
        $vehicle = $this->makeVehicle($tenant, $branch, $category, ['default_workshop_id' => $workshop->id]);
        $product = $this->makeProduct($tenant);
        app(InventoryService::class)->receive($warehouse, $product, 20, 15, 'OPENING', null, null, null);

        [, $token] = $this->makeTenantUser($tenant, $this->fullPermissions());
        $headers = $this->authHeaders($token);

        return [$tenant, $branch, $workshop, $warehouse, $vehicle, $product, $headers];
    }

    public function test_work_order_without_dependencies_closes_normally(): void
    {
        [, , $workshop, , $vehicle, , $headers] = $this->setUp2();

        $create = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $headers)->assertStatus(201);
        $id = $create->json('data.id');

        $this->driveToQcPending($id, $headers);
        $this->postJson("/api/v1/app/work-orders/{$id}/complete", [], $headers)->assertOk()->assertJsonPath('data.status', 'COMPLETED');
        $this->postJson("/api/v1/app/work-orders/{$id}/close", [], $headers)->assertOk()->assertJsonPath('data.status', 'CLOSED');
    }

    public function test_closure_is_blocked_while_a_planned_part_is_still_issued(): void
    {
        [, , $workshop, $warehouse, $vehicle, $product, $headers] = $this->setUp2();

        $create = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $headers)->assertStatus(201);
        $id = $create->json('data.id');

        $this->driveToInProgress($id, $headers);

        $partId = $this->issueThroughPartRequest(WorkOrder::query()->findOrFail($id), $product, 2, $warehouse)->id;

        $this->postJson("/api/v1/app/work-orders/{$id}/submit-to-qc", [], $headers)->assertOk();
        $this->postJson("/api/v1/app/work-orders/{$id}/complete", [], $headers)->assertStatus(422);

        // Reconcile: consume the part, then closure succeeds.
        $this->postJson("/api/v1/app/work-orders/{$id}/planned-parts/{$partId}/consume", [], $headers)->assertOk();
        $this->postJson("/api/v1/app/work-orders/{$id}/complete", [], $headers)->assertOk()->assertJsonPath('data.status', 'COMPLETED');
        $this->postJson("/api/v1/app/work-orders/{$id}/close", [], $headers)->assertOk()->assertJsonPath('data.status', 'CLOSED');
    }

    public function test_closure_succeeds_when_issued_quantity_is_fully_consumed_or_returned_even_if_status_is_stale(): void
    {
        [$tenant, , $workshop, , $vehicle, $product, $headers] = $this->setUp2();

        $create = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $headers)->assertStatus(201);
        $id = $create->json('data.id');

        $this->driveToQcPending($id, $headers);

        WorkOrderPlannedPart::query()->create([
            'tenant_id' => $tenant->id,
            'work_order_id' => $id,
            'product_id' => $product->id,
            'description' => 'Engine oil',
            'quantity' => 5,
            'planned_quantity' => 5,
            'issued_quantity' => 5,
            'consumed_quantity' => 4,
            'returned_quantity' => 1,
            'status' => 'ISSUED',
        ]);

        $this->postJson("/api/v1/app/work-orders/{$id}/complete", [], $headers)
            ->assertOk()->assertJsonPath('data.status', 'COMPLETED');
    }

    public function test_closure_is_blocked_while_a_removed_tire_is_still_in_retread(): void
    {
        [$tenant, , $workshop, , $vehicle, $tireProductBase, $headers] = $this->setUp2();
        $tireProduct = $this->makeProduct($tenant, null, null, ['product_type' => 'TIRE']);

        $create = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $headers)->assertStatus(201);
        $woId = $create->json('data.id');

        $tire = Tire::query()->create(['tenant_id' => $tenant->id, 'product_id' => $tireProduct->id, 'serial_number' => 'SN-CLOSURE-GUARD', 'current_status' => 'IN_STOCK']);
        $this->postJson("/api/v1/app/tires/{$tire->id}/install", ['vehicle_id' => $vehicle->id, 'wheel_position' => 'FRONT_LEFT'], $headers)->assertStatus(201);

        $this->postJson("/api/v1/app/tires/{$tire->id}/remove", [
            'removal_reason' => 'Worn tread', 'disposition' => 'RETREAD', 'work_order_id' => $woId,
        ], $headers)->assertStatus(201);

        $tire->refresh();
        $this->assertSame('RETREAD', $tire->current_status);

        $partner = $this->makePartner($tenant, ['partner_type' => 'EXTERNAL_WORKSHOP']);
        $retread = app(TireService::class)->retread($tire, $partner->id, 500000, 'sent for retread', null);

        $this->driveToQcPending($woId, $headers);
        $this->postJson("/api/v1/app/work-orders/{$woId}/complete", [], $headers)->assertStatus(422);

        // Receiving alone still does not resolve it (Phase E, G-36) — the tire moves to
        // UNDER_INSPECTION, which is itself an unresolved status, so closure stays blocked.
        $tireService = app(TireService::class);
        $retread = $tireService->receiveRetread($retread, null);
        $tire->refresh();
        $this->assertSame('UNDER_INSPECTION', $tire->current_status);
        $this->postJson("/api/v1/app/work-orders/{$woId}/complete", [], $headers)->assertStatus(422);

        // Only a completed final inspection + approval actually resolves it.
        $retread = $tireService->finalInspectRetread($retread, 'SAFE', 'Passed final inspection', null);
        $tireService->approveRetread($retread, 'RETURN_TO_SERVICE', 'Meets return-to-service criteria', (string) Str::uuid());
        $tire->refresh();
        // Approved back to REMOVED (awaiting its Used Tire Management inspection) — no longer blocks closure.
        $this->assertSame('REMOVED', $tire->current_status);

        $this->postJson("/api/v1/app/work-orders/{$woId}/complete", [], $headers)->assertOk()->assertJsonPath('data.status', 'COMPLETED');
        $this->postJson("/api/v1/app/work-orders/{$woId}/close", [], $headers)->assertOk()->assertJsonPath('data.status', 'CLOSED');
    }
}
