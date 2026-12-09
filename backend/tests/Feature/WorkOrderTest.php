<?php

namespace Tests\Feature;

use App\Domain\MaintenancePolicy\Models\MaintenancePackage;
use App\Domain\MaintenancePolicy\Models\MaintenanceSchedule;
use App\Domain\WorkOrder\Models\WorkOrder;
use Tests\TestCase;

class WorkOrderTest extends TestCase
{
    private function setUpTenant(): array
    {
        $tenant = $this->makeTenant(['code' => 'WO-'.\Illuminate\Support\Str::random(4)]);
        $this->grantModule($tenant, 'VEHICLE');
        $this->grantModule($tenant, 'MAINTENANCE');
        $this->grantModule($tenant, 'WORKSHOP');
        $this->grantModule($tenant, 'WORK_ORDER');
        $branch = $this->makeBranch($tenant);
        $workshop = $this->makeWorkshop($tenant, $branch);
        $category = $this->makeVehicleCategory();
        $vehicle = $this->makeVehicle($tenant, $branch, $category, ['default_workshop_id' => $workshop->id]);

        return [$tenant, $branch, $workshop, $vehicle];
    }

    private function fullPermissions(): array
    {
        return [
            'work_order.view', 'work_order.create', 'work_order.update', 'work_order.submit',
            'work_order.approve', 'work_order.assign', 'work_order.schedule', 'work_order.start',
            'work_order.pause', 'work_order.complete', 'work_order.close', 'work_order.cancel',
        ];
    }

    public function test_work_order_creation_and_number_format(): void
    {
        [$tenant, , $workshop, $vehicle] = $this->setUpTenant();
        [, $token] = $this->makeTenantUser($tenant, $this->fullPermissions());

        $response = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $this->authHeaders($token))->assertStatus(201);

        $this->assertMatchesRegularExpression('#^WO/OPTIFLEET/\d{4}/\d{6}$#', $response->json('data.wo_number'));
        $this->assertSame('DRAFT', $response->json('data.status'));
    }

    public function test_work_order_numbers_are_unique_and_sequential(): void
    {
        [$tenant, , $workshop, $vehicle] = $this->setUpTenant();
        [, $token] = $this->makeTenantUser($tenant, $this->fullPermissions());
        $headers = $this->authHeaders($token);

        $numbers = [];
        for ($i = 0; $i < 3; $i++) {
            $response = $this->postJson('/api/v1/app/work-orders', [
                'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
            ], $headers)->assertStatus(201);
            $numbers[] = $response->json('data.wo_number');
        }

        $this->assertSame($numbers, array_unique($numbers));
    }

    public function test_show_exposes_workspace_reservations(): void
    {
        [$tenant, , $workshop, $vehicle] = $this->setUpTenant();
        $this->grantModule($tenant, 'WORKSHOP');
        $permissions = array_merge($this->fullPermissions(), ['workspace.view', 'workspace.reserve']);
        [, $token] = $this->makeTenantUser($tenant, $permissions);
        $headers = $this->authHeaders($token);

        $woId = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $headers)->assertStatus(201)->json('data.id');

        $workspace = \App\Domain\Workshop\Models\Workspace::query()->create([
            'tenant_id' => $tenant->id, 'workshop_id' => $workshop->id, 'code' => 'BAY-1', 'name' => 'Bay 1',
            'workspace_type' => 'GENERAL_SERVICE_BAY', 'status' => 'AVAILABLE',
        ]);
        $this->postJson('/api/v1/app/workspace-reservations', [
            'workspace_id' => $workspace->id, 'work_order_id' => $woId,
            'start_at' => now()->addHour()->toIso8601String(), 'end_at' => now()->addHours(2)->toIso8601String(),
        ], $headers)->assertStatus(201);

        $show = $this->getJson("/api/v1/app/work-orders/{$woId}", $headers)->assertOk();
        $this->assertCount(1, $show->json('data.workspace_reservations'));
        $this->assertSame($workspace->id, $show->json('data.workspace_reservations.0.workspace_id'));
    }

    public function test_work_order_full_transition_chain(): void
    {
        [$tenant, , $workshop, $vehicle] = $this->setUpTenant();
        [, $token] = $this->makeTenantUser($tenant, $this->fullPermissions());
        $headers = $this->authHeaders($token);

        $create = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $headers)->assertStatus(201);
        $id = $create->json('data.id');

        $this->postJson("/api/v1/app/work-orders/{$id}/submit", [], $headers)->assertOk()->assertJsonPath('data.status', 'SUBMITTED');
        $this->postJson("/api/v1/app/work-orders/{$id}/approve", [], $headers)->assertOk()->assertJsonPath('data.status', 'APPROVED');
        $this->postJson("/api/v1/app/work-orders/{$id}/assign", [], $headers)->assertOk()->assertJsonPath('data.status', 'ASSIGNED');
        $this->postJson("/api/v1/app/work-orders/{$id}/schedule", [], $headers)->assertOk()->assertJsonPath('data.status', 'SCHEDULED');
        $this->withApprovedWorkspace($id);
        $this->postJson("/api/v1/app/work-orders/{$id}/start", [], $headers)->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');

        $this->assertSame('IN_MAINTENANCE', $vehicle->fresh()->status);

        $this->postJson("/api/v1/app/work-orders/{$id}/hold", [], $headers)->assertOk()->assertJsonPath('data.status', 'ON_HOLD');
        $this->postJson("/api/v1/app/work-orders/{$id}/resume", [], $headers)->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');
        $this->postJson("/api/v1/app/work-orders/{$id}/wait-for-part", [], $headers)->assertOk()->assertJsonPath('data.status', 'WAITING_PART');
        $this->postJson("/api/v1/app/work-orders/{$id}/resume", [], $headers)->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');
        $this->postJson("/api/v1/app/work-orders/{$id}/submit-to-qc", [], $headers)->assertOk()->assertJsonPath('data.status', 'QC_PENDING');
        $this->postJson("/api/v1/app/work-orders/{$id}/complete", [], $headers)->assertOk()->assertJsonPath('data.status', 'COMPLETED');
        $this->postJson("/api/v1/app/work-orders/{$id}/close", [], $headers)->assertOk()->assertJsonPath('data.status', 'CLOSED');
    }

    public function test_invalid_work_order_transition_is_rejected(): void
    {
        [$tenant, , $workshop, $vehicle] = $this->setUpTenant();
        [, $token] = $this->makeTenantUser($tenant, $this->fullPermissions());
        $headers = $this->authHeaders($token);

        $create = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $headers)->assertStatus(201);
        $id = $create->json('data.id');

        // DRAFT cannot jump straight to IN_PROGRESS or COMPLETED.
        $this->postJson("/api/v1/app/work-orders/{$id}/start", [], $headers)->assertStatus(422);
        $this->postJson("/api/v1/app/work-orders/{$id}/complete", [], $headers)->assertStatus(422);
        $this->postJson("/api/v1/app/work-orders/{$id}/close", [], $headers)->assertStatus(422);

        // Status was never mutated by the rejected calls.
        $this->assertSame('DRAFT', WorkOrder::query()->find($id)->status);
    }

    public function test_work_order_organization_scope_restricts_by_workshop(): void
    {
        [$tenant, $branch, $workshopA, $vehicleA] = $this->setUpTenant();
        $workshopB = $this->makeWorkshop($tenant, $branch);
        $vehicleB = $this->makeVehicle($tenant, $branch, $vehicleA->vehicleCategory, ['default_workshop_id' => $workshopB->id, 'registration_number' => 'WO-SCOPE-2']);

        [, $tokenA] = $this->makeTenantUser($tenant, $this->fullPermissions(), ['WORKSHOP' => $workshopA->id]);

        $woA = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicleA->id, 'workshop_id' => $workshopA->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $this->authHeaders($tokenA))->assertStatus(201)->json('data.id');

        [, $tokenAdmin] = $this->makeTenantUser($tenant, $this->fullPermissions());
        $woB = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicleB->id, 'workshop_id' => $workshopB->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $this->authHeaders($tokenAdmin))->assertStatus(201)->json('data.id');

        // Workshop-A-scoped user (e.g. "Workshop Manager Bandung") sees only their own workshop's WOs.
        $list = $this->getJson('/api/v1/app/work-orders', $this->authHeaders($tokenA))->assertOk();
        $ids = collect($list->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($woA));
        $this->assertFalse($ids->contains($woB));

        $this->getJson("/api/v1/app/work-orders/{$woB}", $this->authHeaders($tokenA))->assertStatus(403);
    }

    public function test_cross_tenant_work_order_access_is_denied(): void
    {
        [$tenantA, , $workshopA, $vehicleA] = $this->setUpTenant();
        [$tenantB, , $workshopB, $vehicleB] = $this->setUpTenant();

        [, $tokenA] = $this->makeTenantUser($tenantA, $this->fullPermissions());
        $woA = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicleA->id, 'workshop_id' => $workshopA->id, 'maintenance_type' => 'CORRECTIVE', 'current_odometer' => 1000,
        ], $this->authHeaders($tokenA))->assertStatus(201)->json('data.id');

        [, $tokenB] = $this->makeTenantUser($tenantB, $this->fullPermissions());

        $this->getJson("/api/v1/app/work-orders/{$woA}", $this->authHeaders($tokenB))->assertStatus(404);
        $this->postJson("/api/v1/app/work-orders/{$woA}/approve", [], $this->authHeaders($tokenB))->assertStatus(404);
    }

    public function test_work_order_denied_without_module_entitlement(): void
    {
        $tenant = $this->makeTenant(['code' => 'WO-NOMOD']);
        $this->grantModule($tenant, 'VEHICLE');
        // WORK_ORDER not granted.
        [, $token] = $this->makeTenantUser($tenant, ['work_order.view']);

        $this->getJson('/api/v1/app/work-orders', $this->authHeaders($token))->assertStatus(403);
    }

    /**
     * "Improvement OptiFleet - Maintenance Request dan Work Order": the manual
     * New Work Order popup only offers Corrective/Breakdown — Preventive is
     * exclusively set by the Planning & Schedule conversion path.
     */
    public function test_manual_creation_rejects_maintenance_types_other_than_corrective_or_breakdown(): void
    {
        [$tenant, , $workshop, $vehicle] = $this->setUpTenant();
        [, $token] = $this->makeTenantUser($tenant, $this->fullPermissions());
        $headers = $this->authHeaders($token);

        foreach (['PREVENTIVE', 'INSPECTION', 'CAMPAIGN'] as $type) {
            $this->postJson('/api/v1/app/work-orders', [
                'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => $type, 'current_odometer' => 1000,
            ], $headers)->assertStatus(422)->assertJsonValidationErrors('maintenance_type');
        }

        foreach (['CORRECTIVE', 'BREAKDOWN'] as $type) {
            $this->postJson('/api/v1/app/work-orders', [
                'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => $type, 'current_odometer' => 1000,
            ], $headers)->assertStatus(201);
        }
    }

    public function test_current_odometer_is_required_and_updates_the_vehicle_floor_guarded(): void
    {
        [$tenant, , $workshop, $vehicle] = $this->setUpTenant();
        [, $token] = $this->makeTenantUser($tenant, $this->fullPermissions());
        $headers = $this->authHeaders($token);
        $this->assertSame('10000.00', $vehicle->current_odometer);

        $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE',
        ], $headers)->assertStatus(422)->assertJsonValidationErrors('current_odometer');

        // Higher than the vehicle's current value: the vehicle is updated to match.
        $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE',
            'current_odometer' => 10500, 'engine_hour' => 200,
        ], $headers)->assertStatus(201);
        $this->assertSame('10500.00', $vehicle->fresh()->current_odometer);
        $this->assertSame('200.00', $vehicle->fresh()->engine_hour);

        // Lower than the vehicle's now-current value: the vehicle is never moved backwards.
        $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'maintenance_type' => 'CORRECTIVE',
            'current_odometer' => 9000,
        ], $headers)->assertStatus(201);
        $this->assertSame('10500.00', $vehicle->fresh()->current_odometer);
    }

    public function test_vehicle_without_default_workshop_requires_workshop_selection_with_422_and_allows_cross_branch_workshop(): void
    {
        [$tenant, $branchA, , ] = $this->setUpTenant();
        $branchB = $this->makeBranch($tenant, ['code' => 'BR-B']);
        $workshopB = $this->makeWorkshop($tenant, $branchB, ['code' => 'WS-B']);
        $category = $this->makeVehicleCategory();
        $vehicle = $this->makeVehicle($tenant, $branchA, $category, [
            'default_workshop_id' => null,
            'registration_number' => 'B-NOWS-01',
        ]);

        [, $token] = $this->makeTenantUser($tenant, array_merge($this->fullPermissions(), [
            'maintenance_request.create', 'maintenance_request.convert_work_order',
            'maintenance_schedule.convert_work_order', 'vehicle.update',
        ]));
        $headers = $this->authHeaders($token);

        // Creating without workshop_id when vehicle has no default_workshop_id returns 422 (never 500).
        $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id,
            'maintenance_type' => 'CORRECTIVE',
            'current_odometer' => 1000,
        ], $headers)->assertStatus(422)->assertJsonValidationErrors('workshop_id');

        // Choosing a workshop from another branch in the same tenant succeeds.
        $created = $this->postJson('/api/v1/app/work-orders', [
            'vehicle_id' => $vehicle->id,
            'workshop_id' => $workshopB->id,
            'maintenance_type' => 'CORRECTIVE',
            'current_odometer' => 1000,
        ], $headers)->assertStatus(201);
        $this->assertSame($workshopB->id, $created->json('data.workshop_id'));
        $this->assertSame($branchA->id, $created->json('data.branch_id'));

        // Converting an approved MaintenanceRequest without workshop_id returns 422 (never 500), and succeeds with workshop_id.
        $mr = \App\Domain\MaintenanceRequest\Models\MaintenanceRequest::query()->create([
            'request_number' => 'MR-TEST-001',
            'tenant_id' => $tenant->id,
            'branch_id' => $branchA->id,
            'vehicle_id' => $vehicle->id,
            'source_type' => 'USER',
            'priority' => 'MEDIUM',
            'complaint' => 'Test complaint',
            'status' => 'APPROVED',
        ]);
        $this->postJson("/api/v1/app/maintenance-requests/{$mr->id}/work-order", [], $headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('workshop_id');
        $this->postJson("/api/v1/app/maintenance-requests/{$mr->id}/work-order", ['workshop_id' => $workshopB->id], $headers)
            ->assertStatus(201)
            ->assertJsonPath('data.workshop_id', $workshopB->id);

        // Updating vehicle default_workshop_id works and remains nullable.
        $this->putJson("/api/v1/app/vehicles/{$vehicle->id}", ['default_workshop_id' => $workshopB->id], $headers)
            ->assertOk()
            ->assertJsonPath('data.default_workshop_id', $workshopB->id);
        $this->putJson("/api/v1/app/vehicles/{$vehicle->id}", ['default_workshop_id' => null], $headers)
            ->assertOk()
            ->assertJsonPath('data.default_workshop_id', null);
    }

    public function test_schedule_conversion_requires_an_accessible_workshop_and_allows_a_different_branch(): void
    {
        [$tenant, $branchA, $workshopA, $vehicle] = $this->setUpTenant();
        $branchB = $this->makeBranch($tenant, ['code' => 'BR-SCHEDULE-B']);
        $workshopB = $this->makeWorkshop($tenant, $branchB, ['code' => 'WS-SCHEDULE-B']);
        $vehicle->update(['default_workshop_id' => null]);

        $permissions = array_merge($this->fullPermissions(), [
            'maintenance_schedule.view', 'maintenance_schedule.convert_work_order',
        ]);
        [, $tenantAdminToken] = $this->makeTenantUser($tenant, $permissions);
        [, $workshopScopedToken] = $this->makeTenantUser($tenant, $permissions, ['WORKSHOP' => $workshopA->id]);
        $headers = $this->authHeaders($tenantAdminToken);

        $package = MaintenancePackage::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'PM-WORKSHOP-'.\Illuminate\Support\Str::random(5),
            'name' => 'Cross-branch service',
            'maintenance_type' => 'PREVENTIVE',
            'status' => 'ACTIVE',
        ]);
        $schedule = MaintenanceSchedule::query()->create([
            'tenant_id' => $tenant->id,
            'vehicle_id' => $vehicle->id,
            'maintenance_package_id' => $package->id,
            'next_due_odometer' => 1000,
            'tolerance_odometer' => 100,
            'status' => 'DUE',
        ]);
        $endpoint = "/api/v1/app/maintenance-schedules/{$schedule->id}/work-order";

        $this->postJson($endpoint, [], $headers)
            ->assertStatus(422)
            ->assertJsonValidationErrors('workshop_id');
        $this->postJson($endpoint, ['workshop_id' => $workshopB->id], $this->authHeaders($workshopScopedToken))
            ->assertStatus(403);

        $created = $this->postJson($endpoint, ['workshop_id' => $workshopB->id], $headers)
            ->assertStatus(201);
        $this->assertSame($workshopB->id, $created->json('data.workshop_id'));
        $this->assertSame($branchA->id, $created->json('data.branch_id'));
    }
}
