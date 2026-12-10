<?php

namespace Database\Seeders;

use App\Domain\AccessControl\Models\DataScopeAssignment;
use App\Domain\AccessControl\Models\Permission;
use App\Domain\AccessControl\Models\Role;
use App\Domain\AccessControl\Models\RoleAssignment;
use App\Domain\ComponentAsset\Models\ComponentAsset;
use App\Domain\Identity\Models\Tenant;
use App\Domain\Identity\Models\TenantUser;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\InventoryService;
use App\Domain\MasterData\Models\ComponentCategory;
use App\Domain\MasterData\Models\ComponentGroup;
use App\Domain\MasterData\Models\VehicleBrand;
use App\Domain\MasterData\Models\VehicleCategory;
use App\Domain\MasterData\Models\VehicleModel as VehicleModelMaster;
use App\Domain\Organization\Models\Branch;
use App\Domain\Organization\Models\Warehouse;
use App\Domain\Organization\Models\WarehouseRack;
use App\Domain\Organization\Models\WarehouseZone;
use App\Domain\Organization\Models\Workshop;
use App\Domain\Partner\Models\Partner;
use App\Domain\ProductMaster\Models\EquipmentType;
use App\Domain\ProductMaster\Models\Product;
use App\Domain\ProductMaster\Models\ProductCategory;
use App\Domain\ProductMaster\Models\StorageRequirement;
use App\Domain\ProductMaster\Models\ToolType;
use App\Domain\ProductMaster\Models\Uom;
use App\Domain\ProductMaster\Services\ProductCreationService;
use App\Domain\Procurement\Models\PurchaseOrder;
use App\Domain\Procurement\Services\GoodsReceiptService;
use App\Domain\Procurement\Services\PurchaseOrderService;
use App\Domain\Procurement\Services\PurchaseRequestService;
use App\Domain\Procurement\Services\RfqService;
use App\Domain\Tire\Models\Rim;
use App\Domain\Tire\Models\Tire;
use App\Domain\Tire\Models\TireLoadIndex;
use App\Domain\Tire\Models\TirePlyRating;
use App\Domain\Tire\Models\TireSpeedRating;
use App\Domain\Tire\Models\VehicleWheelConfigurationMapping;
use App\Domain\Tire\Models\WheelConfigurationMaster;
use App\Domain\Tire\Services\RimRegistrationService;
use App\Domain\Tire\Services\TireRegistrationService;
use App\Domain\Tire\Services\VehicleWheelConfigurationMappingService;
use App\Domain\Tire\Services\WheelConfigurationMasterService;
use App\Domain\Vehicle\Models\Vehicle;
use App\Domain\Workshop\Models\Worker;
use App\Domain\Workshop\Models\WorkerType;
use App\Domain\Workshop\Models\Workspace;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use LogicException;

/**
 * Complete, tenant-scoped demo data for Demo Ekosistem. Run after the OptiNexus
 * tenant has been provisioned and the normal OptiFleet reference-data seeders
 * have run: php artisan db:seed --class=Database\\Seeders\\DemoEkosistemDataSeeder.
 *
 * This is local/demo data only. Stable tenant codes, product names, serials,
 * roles, and transaction notes make reruns idempotent.
 */
class DemoEkosistemDataSeeder extends Seeder
{
    private const TENANT_CODE = 'DEMO-EKOSISTEM';

    private Tenant $tenant;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) && ! filter_var(env('ECOSYSTEM_ALLOW_DEMO_SEED', false), FILTER_VALIDATE_BOOL)) {
            throw new LogicException('Demo Ekosistem data is local-only. Set ECOSYSTEM_ALLOW_DEMO_SEED=true to allow it elsewhere.');
        }

        $this->tenant = Tenant::query()->where('code', self::TENANT_CODE)->firstOrFail();
        if (! $this->tenant->optinexus_tenant_id || $this->tenant->governance_mode !== 'CENTRAL') {
            throw new LogicException('DEMO-EKOSISTEM must be linked to an active OptiNexus tenant before it is seeded.');
        }

        $context = app(TenantContext::class);
        $previousTenantId = $context->tenantId();
        $context->setTenantId($this->tenant->id);

        try {
            DB::transaction(function (): void {
                $organization = $this->seedOrganization();
                $accounts = $this->seedAccessAccounts($organization);
                $models = $this->seedVehicleMasters();
                $vehicles = $this->seedVehicles($organization, $models);
                $catalog = $this->seedProducts($organization, $models);
                $wheelConfigurations = $this->seedWheelConfigurations($accounts['Fleet Manager']);
                $this->mapVehicles($vehicles, $wheelConfigurations, $accounts['Fleet Manager']);
                $vendors = $this->seedVendors();
                $tireStock = $this->seedTires($catalog, $organization);
                $this->seedRims($catalog, $models, $organization);
                $this->seedOpeningStock($catalog, $tireStock, $organization, $accounts['Warehouse Manager']);
                $this->seedWorkshopResources($organization, $models);
                $this->seedProcurement($catalog, $vendors, $organization, $accounts['Procurement Officer']);
            });
        } finally {
            $context->setTenantId($previousTenantId);
        }

        $this->command?->info('Demo Ekosistem fleet data is ready.');
    }

    /**
     * @return array{
     *   branches: array<string, Branch>,
     *   workshops: array<string, Workshop>,
     *   warehouses: array<string, Warehouse>,
     *   default_bins: array<string, string>
     * }
     */
    private function seedOrganization(): array
    {
        $branches = [];
        foreach ([
            ['code' => 'DEMO-JKT', 'name' => 'Jakarta Branch', 'city' => 'Jakarta', 'province' => 'DKI Jakarta'],
            ['code' => 'DEMO-BDG', 'name' => 'Bandung Branch', 'city' => 'Bandung', 'province' => 'Jawa Barat'],
        ] as $definition) {
            $branches[$definition['code']] = Branch::query()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'code' => $definition['code']],
                $definition + ['status' => 'ACTIVE']
            );
        }

        $workshops = [];
        foreach ([
            ['branch' => 'DEMO-JKT', 'sequence' => 1, 'name' => 'Jakarta Central Workshop'],
            ['branch' => 'DEMO-JKT', 'sequence' => 2, 'name' => 'Jakarta East Workshop'],
            ['branch' => 'DEMO-BDG', 'sequence' => 1, 'name' => 'Bandung Central Workshop'],
            ['branch' => 'DEMO-BDG', 'sequence' => 2, 'name' => 'Bandung West Workshop'],
        ] as $definition) {
            $code = $definition['branch'].'-WS'.$definition['sequence'];
            $workshops[$code] = Workshop::query()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'code' => $code],
                [
                    'branch_id' => $branches[$definition['branch']]->id,
                    'name' => $definition['name'],
                    'workshop_type' => 'INTERNAL',
                    'address' => $definition['branch'] === 'DEMO-JKT' ? 'Jakarta, Indonesia' : 'Bandung, Indonesia',
                    'capacity' => 8,
                    'number_of_service_bays' => 3,
                    'status' => 'ACTIVE',
                ]
            );
        }

        $warehouseDefinitions = [];
        foreach ($branches as $branchCode => $branch) {
            $warehouseDefinitions[] = [
                'code' => $branchCode.'-CWH', 'name' => $branch->name.' Central Parts Warehouse',
                'branch_id' => $branch->id, 'workshop_id' => null, 'warehouse_type' => 'CENTRAL',
            ];
            $warehouseDefinitions[] = [
                'code' => $branchCode.'-BWH', 'name' => $branch->name.' Branch Store',
                'branch_id' => $branch->id, 'workshop_id' => null, 'warehouse_type' => 'BRANCH',
            ];
            foreach ([1, 2] as $sequence) {
                $workshopCode = $branchCode.'-WS'.$sequence;
                foreach ([1, 2] as $warehouseSequence) {
                    $code = $branchCode === 'DEMO-JKT' && $sequence === 1 && $warehouseSequence === 1
                        ? $branchCode.'-WH1'
                        : $workshopCode.'-WH'.$warehouseSequence;
                    $warehouseDefinitions[] = [
                        'code' => $code,
                        'name' => $workshops[$workshopCode]->name.' '.($warehouseSequence === 1 ? 'Parts Store' : 'Tyre & Bulk Store'),
                        'branch_id' => $branch->id,
                        'workshop_id' => $workshops[$workshopCode]->id,
                        'warehouse_type' => 'WORKSHOP',
                    ];
                }
            }
        }

        $warehouses = [];
        foreach ($warehouseDefinitions as $definition) {
            $warehouses[$definition['code']] = Warehouse::query()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'code' => $definition['code']],
                $definition + ['status' => 'ACTIVE']
            );
        }

        $defaultBins = $this->seedStorageLayout(array_values($warehouses));

        return compact('branches', 'workshops', 'warehouses') + ['default_bins' => $defaultBins];
    }

    /**
     * Every warehouse gets 2 zones, 10 racks per zone, and 10 bins per rack.
     * Racks and bins are bulk-upserted to keep a full demo seed fast.
     *
     * @param  list<Warehouse>  $warehouses
     * @return array<string, string> warehouse code => default bin id
     */
    private function seedStorageLayout(array $warehouses): array
    {
        $zoneIds = [];
        foreach ($warehouses as $warehouse) {
            foreach ([
                ['code' => 'DEMO-PICK', 'name' => 'Fast-Moving Parts'],
                ['code' => 'DEMO-BULK', 'name' => 'Bulk and Tyre Storage'],
            ] as $definition) {
                $zone = WarehouseZone::query()->updateOrCreate(
                    ['tenant_id' => $this->tenant->id, 'warehouse_id' => $warehouse->id, 'code' => $definition['code']],
                    ['name' => $definition['name'], 'status' => 'ACTIVE']
                );
                $zoneIds[$warehouse->code][$zone->id] = $zone->id;
            }
        }

        $now = now();
        $rackRows = [];
        foreach ($zoneIds as $warehouseZones) {
            foreach ($warehouseZones as $zoneId) {
                for ($rackNumber = 1; $rackNumber <= 10; $rackNumber++) {
                    $code = sprintf('R%02d', $rackNumber);
                    $rackRows[] = [
                        'id' => (string) Str::uuid(),
                        'tenant_id' => $this->tenant->id,
                        'warehouse_zone_id' => $zoneId,
                        'code' => $code,
                        'name' => 'Rack '.$rackNumber,
                        'status' => 'ACTIVE',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }
        foreach (array_chunk($rackRows, 500) as $chunk) {
            DB::table('warehouse_racks')->upsert($chunk, ['warehouse_zone_id', 'code'], ['name', 'status', 'updated_at']);
        }

        $rackIds = WarehouseRack::query()
            ->whereIn('warehouse_zone_id', collect($zoneIds)->flatten()->all())
            ->get(['id', 'warehouse_zone_id']);
        $bins = [];
        foreach ($rackIds as $rack) {
            for ($binNumber = 1; $binNumber <= 10; $binNumber++) {
                $code = sprintf('B%02d', $binNumber);
                $bins[] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $this->tenant->id,
                    'warehouse_rack_id' => $rack->id,
                    'code' => $code,
                    'name' => 'Bin '.$binNumber,
                    'status' => 'ACTIVE',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($bins, 500) as $chunk) {
            DB::table('warehouse_bins')->upsert($chunk, ['warehouse_rack_id', 'code'], ['name', 'status', 'updated_at']);
        }

        $defaultBins = [];
        foreach ($warehouses as $warehouse) {
            $binId = DB::table('warehouse_bins as bins')
                ->join('warehouse_racks as racks', 'racks.id', '=', 'bins.warehouse_rack_id')
                ->join('warehouse_zones as zones', 'zones.id', '=', 'racks.warehouse_zone_id')
                ->where('zones.warehouse_id', $warehouse->id)
                ->orderBy('zones.code')->orderBy('racks.code')->orderBy('bins.code')
                ->value('bins.id');
            if (! $binId) {
                throw new LogicException("Storage layout did not create a bin for {$warehouse->code}.");
            }
            $defaultBins[$warehouse->code] = $binId;
        }

        return $defaultBins;
    }

    /**
     * @param  array<string, mixed>  $organization
     * @return array<string, User>
     */
    private function seedAccessAccounts(array $organization): array
    {
        $rolePermissions = [
            'Workshop Manager' => [
                'vehicle.view', 'vehicle.status.update', 'inspection.view', 'inspection.review',
                'maintenance_policy.view', 'maintenance_schedule.view', 'maintenance_schedule.manage',
                'maintenance_request.view', 'maintenance_request.review', 'maintenance_request.approve', 'maintenance_request.reject', 'maintenance_request.convert_work_order',
                'breakdown.view', 'breakdown.review', 'breakdown.resolve',
                'work_order.view', 'work_order.submit', 'work_order.approve', 'work_order.reject', 'work_order.assign',
                'work_order.schedule', 'work_order.start', 'work_order.pause', 'work_order.complete', 'work_order.cancel', 'work_order.close',
                'work_order.estimate', 'diagnosis.manage', 'maintenance_job.manage',
                'worker.view', 'worker.manage', 'worker.assign',
                'workspace.view', 'workspace.manage', 'workspace.reserve', 'workspace.approve', 'workspace.block',
                'qc.view', 'qc.perform', 'qc.approve', 'qc.reject', 'vehicle_release.perform', 'maintenance_history.view',
            ],
            'Warehouse Manager' => [
                'product.view', 'product.create', 'product.update',
                'inventory.view', 'inventory.issue', 'inventory.return', 'inventory.adjust', 'inventory.stock_opname', 'inventory.scrap',
                'part_request.view', 'part_request.create', 'part_request.approve', 'part_request.reject', 'part_request.issue',
                'part_return.view', 'part_return.process', 'stock_transfer.view', 'stock_transfer.create', 'stock_transfer.approve',
                'stock_transfer.dispatch', 'stock_transfer.receive',
                'purchase_request.view', 'purchase_request.create', 'purchase_request.submit', 'purchase_request.approve',
                'rfq.view', 'rfq.manage', 'quotation.view', 'quotation.manage', 'quotation.select',
                'purchase_order.view', 'purchase_order.create', 'purchase_order.approve', 'purchase_order.issue',
                'goods_receipt.view', 'goods_receipt.post', 'purchase_return.create', 'purchase_return.decide',
                'purchase_return.receive_redelivery', 'vendor_invoice.view', 'partner.view', 'partner.manage',
                'tire.view', 'tire.manage', 'tire.install', 'tire.rotate', 'tire.inspect', 'tire.remove', 'rim.view', 'rim.manage',
                'component_asset.view', 'component_asset.manage', 'component_asset.install', 'component_asset.remove',
            ],
            'Procurement Officer' => [
                'product.view', 'product.create', 'product.update', 'partner.view', 'partner.manage',
                'inventory.view', 'purchase_request.view', 'purchase_request.create', 'purchase_request.submit', 'purchase_request.approve',
                'rfq.view', 'rfq.manage', 'quotation.view', 'quotation.manage', 'quotation.select',
                'purchase_order.view', 'purchase_order.create', 'purchase_order.approve', 'purchase_order.issue',
                'goods_receipt.view', 'goods_receipt.post', 'purchase_return.create', 'purchase_return.decide',
                'purchase_return.receive_redelivery', 'vendor_invoice.view', 'analytics.procurement.view', 'analytics.vendor.view',
            ],
            'Fleet Manager' => [
                'branch.view', 'workshop.view', 'warehouse.view', 'vehicle_category.view', 'vehicle_brand.view',
                'vehicle.view', 'vehicle.create', 'vehicle.update', 'vehicle.assign', 'vehicle.transfer', 'vehicle.status.update',
                'inspection.view', 'inspection.create', 'inspection.perform', 'inspection.submit',
                'maintenance_policy.view', 'maintenance_schedule.view', 'maintenance_schedule.manage',
                'maintenance_request.view', 'maintenance_request.create', 'breakdown.view', 'breakdown.report',
                'work_order.view', 'work_order.create', 'work_order.update', 'diagnosis.manage', 'maintenance_job.manage',
                'worker.view', 'workspace.view', 'maintenance_history.view', 'product.view',
            ],
            'Accounting' => [
                'vendor_invoice.view', 'vendor_invoice.pay', 'inventory_valuation.view', 'inventory_valuation.verify',
                'analytics.cost.view', 'analytics.inventory.view', 'analytics.procurement.view', 'analytics.vendor.view',
                'workshop_invoice.view', 'workshop_invoice.upload_payment', 'workshop_invoice.view_settlement_history',
                'external_work_order_invoice.view', 'external_work_order_invoice.settle',
                'purchase_order.view', 'goods_receipt.view', 'purchase_return.decide',
            ],
            'Operation Director' => [
                'branch.view', 'workshop.view', 'warehouse.view', 'vehicle_category.view', 'vehicle_brand.view',
                'vehicle.view', 'inspection.view', 'maintenance_policy.view', 'maintenance_schedule.view',
                'maintenance_request.view', 'breakdown.view', 'work_order.view', 'worker.view', 'workspace.view',
                'maintenance_history.view', 'product.view', 'inventory.view', 'partner.view', 'purchase_request.view',
                'purchase_order.view', 'goods_receipt.view', 'tire.view', 'rim.view', 'component_asset.view',
                'analytics.overview.view', 'analytics.fleet.view', 'analytics.maintenance.view', 'analytics.work_order.view',
                'analytics.breakdown.view', 'analytics.workshop.view', 'analytics.mechanic.view', 'analytics.inventory.view',
                'analytics.procurement.view', 'analytics.vendor.view', 'analytics.tire.view', 'analytics.component.view',
                'analytics.warranty.view', 'maintenance_request.approve', 'work_order.approve', 'work_order.close',
                'purchase_request.approve', 'purchase_order.approve', 'stock_transfer.approve',
            ],
            'Finance Director' => [
                'vendor_invoice.view', 'vendor_invoice.pay', 'inventory_valuation.view', 'inventory_valuation.verify',
                'analytics.overview.view', 'analytics.inventory.view', 'analytics.procurement.view', 'analytics.vendor.view', 'analytics.cost.view',
                'purchase_request.view', 'purchase_request.approve', 'purchase_order.view', 'purchase_order.approve',
                'goods_receipt.view', 'purchase_return.decide', 'workshop_invoice.view', 'workshop_invoice.view_settlement_history',
                'external_work_order_invoice.view', 'external_work_order_invoice.settle',
            ],
        ];

        $roles = [];
        foreach ($rolePermissions as $name => $permissionNames) {
            $permissions = Permission::query()->where('scope', 'tenant')->whereIn('name', $permissionNames)->pluck('id', 'name');
            $missing = array_values(array_diff($permissionNames, $permissions->keys()->all()));
            if ($missing !== []) {
                throw new LogicException("Cannot create {$name}; permissions are missing: ".implode(', ', $missing));
            }
            $roles[$name] = Role::query()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'name' => $name, 'scope' => 'tenant'],
                ['is_system' => true, 'description' => $name.' role for Demo Ekosistem']
            );
            $roles[$name]->permissions()->sync($permissions->values()->all());
        }

        $accounts = [];
        foreach ([
            'Workshop Manager' => ['email' => 'workshop.manager@demo-ekosistem.test', 'name' => 'Workshop Manager Demo Ekosistem'],
            'Warehouse Manager' => ['email' => 'warehouse.manager@demo-ekosistem.test', 'name' => 'Warehouse Manager Demo Ekosistem'],
            'Procurement Officer' => ['email' => 'procurement.officer@demo-ekosistem.test', 'name' => 'Procurement Officer Demo Ekosistem'],
            'Fleet Manager' => ['email' => 'fleet.manager@demo-ekosistem.test', 'name' => 'Fleet Manager Demo Ekosistem'],
            'Accounting' => ['email' => 'accounting@demo-ekosistem.test', 'name' => 'Accounting Demo Ekosistem'],
            'Operation Director' => ['email' => 'operation.director@demo-ekosistem.test', 'name' => 'Operation Director Demo Ekosistem'],
            'Finance Director' => ['email' => 'finance.director@demo-ekosistem.test', 'name' => 'Finance Director Demo Ekosistem'],
        ] as $roleName => $definition) {
            $user = User::query()->firstOrCreate(
                ['email' => $definition['email']],
                [
                    'name' => $definition['name'],
                    'password' => Hash::make(Str::random(64)),
                    'user_type' => 'tenant',
                    'status' => 'active',
                ]
            );
            if ($user->user_type !== 'tenant' || $user->status !== 'active') {
                throw new LogicException("Demo account {$definition['email']} already exists in a non-tenant or inactive state.");
            }

            $membership = TenantUser::query()->firstOrCreate(
                ['tenant_id' => $this->tenant->id, 'user_id' => $user->id],
                ['status' => 'active', 'joined_at' => now()]
            );
            if ($membership->status !== 'active') {
                throw new LogicException("Demo account {$definition['email']} has an inactive tenant membership.");
            }
            RoleAssignment::query()->firstOrCreate([
                'user_id' => $user->id, 'tenant_id' => $this->tenant->id, 'role_id' => $roles[$roleName]->id,
            ]);
            DataScopeAssignment::query()->firstOrCreate([
                'user_id' => $user->id, 'tenant_id' => $this->tenant->id, 'scope_type' => 'TENANT', 'scope_resource_id' => null,
            ]);
            $accounts[$roleName] = $user;
        }

        return $accounts;
    }

    /**
     * @return array<string, array{brand: VehicleBrand, model: VehicleModelMaster, category: VehicleCategory}>
     */
    private function seedVehicleMasters(): array
    {
        $categories = VehicleCategory::query()->whereNull('tenant_id')->whereIn('code', [
            'VC-PCAR', 'VC-VAN', 'VC-TRUCK', 'VC-BUS',
        ])->get()->keyBy('code');
        foreach (['VC-PCAR', 'VC-VAN', 'VC-TRUCK', 'VC-BUS'] as $code) {
            if (! $categories->has($code)) {
                throw new LogicException("Vehicle category {$code} has not been seeded.");
            }
        }

        $brandDefinitions = [
            'TOYOTA' => ['name' => 'Toyota', 'categories' => ['VC-PCAR']],
            'DAIHATSU' => ['name' => 'Daihatsu', 'categories' => ['VC-PCAR', 'VC-VAN']],
            'ISUZU' => ['name' => 'Isuzu', 'categories' => ['VC-TRUCK']],
            'MITSUBISHI-FUSO' => ['name' => 'Mitsubishi Fuso', 'categories' => ['VC-TRUCK']],
            'HINO' => ['name' => 'Hino', 'categories' => ['VC-TRUCK', 'VC-BUS']],
        ];
        $brands = [];
        foreach ($brandDefinitions as $code => $definition) {
            $brand = VehicleBrand::query()->withoutGlobalScopes()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'code' => 'DEMO-'.$code],
                ['name' => $definition['name'], 'is_system' => false, 'status' => 'ACTIVE']
            );
            $brand->vehicleCategories()->syncWithoutDetaching(collect($definition['categories'])->map(fn ($categoryCode) => $categories[$categoryCode]->id)->all());
            $brands[$code] = $brand;
        }

        $definitions = [
            'AVANZA' => ['brand' => 'TOYOTA', 'code' => 'AVANZA', 'name' => 'Avanza', 'category' => 'VC-PCAR'],
            'INNOVA' => ['brand' => 'TOYOTA', 'code' => 'INNOVA-ZENIX', 'name' => 'Innova Zenix', 'category' => 'VC-PCAR'],
            'GRAN-MAX' => ['brand' => 'DAIHATSU', 'code' => 'GRAN-MAX', 'name' => 'Gran Max', 'category' => 'VC-VAN'],
            'TERIOS' => ['brand' => 'DAIHATSU', 'code' => 'TERIOS', 'name' => 'Terios', 'category' => 'VC-PCAR'],
            'ELF-NMR' => ['brand' => 'ISUZU', 'code' => 'ELF-NMR', 'name' => 'Elf NMR', 'category' => 'VC-TRUCK'],
            'GIGA' => ['brand' => 'ISUZU', 'code' => 'GIGA-FVM', 'name' => 'Giga FVM', 'category' => 'VC-TRUCK'],
            'CANTER' => ['brand' => 'MITSUBISHI-FUSO', 'code' => 'CANTER-FE74', 'name' => 'Fuso Canter FE74', 'category' => 'VC-TRUCK'],
            'FIGHTER' => ['brand' => 'MITSUBISHI-FUSO', 'code' => 'FIGHTER-FN', 'name' => 'Fuso Fighter FN', 'category' => 'VC-TRUCK'],
            'DUTRO' => ['brand' => 'HINO', 'code' => 'DUTRO-110SD', 'name' => 'Dutro 110 SD', 'category' => 'VC-TRUCK'],
            'RK8' => ['brand' => 'HINO', 'code' => 'RK8-R260', 'name' => 'RK8 R260 Bus', 'category' => 'VC-BUS'],
        ];

        $models = [];
        foreach ($definitions as $key => $definition) {
            $model = VehicleModelMaster::query()->withoutGlobalScopes()->updateOrCreate(
                [
                    'tenant_id' => $this->tenant->id,
                    'vehicle_brand_id' => $brands[$definition['brand']]->id,
                    'code' => 'DEMO-'.$definition['code'],
                ],
                ['name' => $definition['name'], 'is_system' => false, 'status' => 'ACTIVE']
            );
            $models[$key] = [
                'brand' => $brands[$definition['brand']],
                'model' => $model,
                'category' => $categories[$definition['category']],
            ];
        }

        return $models;
    }

    /**
     * @param  array<string, mixed>  $organization
     * @param  array<string, array{brand: VehicleBrand, model: VehicleModelMaster, category: VehicleCategory}>  $models
     * @return array<string, Vehicle>
     */
    private function seedVehicles(array $organization, array $models): array
    {
        $definitions = [
            'JKT-CAR-01' => [
                'registration' => 'B 1824 DME', 'model' => 'AVANZA', 'type' => 'PASSENGER_CAR',
                'branch' => 'DEMO-JKT', 'workshop' => 'DEMO-JKT-WS1', 'axles' => 2, 'wheels' => 5,
                'year' => 2023, 'month' => 4, 'odometer' => 32800, 'fuel' => 'GASOLINE', 'transmission' => 'AUTOMATIC',
            ],
            'JKT-TRUCK-01' => [
                'registration' => 'B 9012 DME', 'model' => 'ELF-NMR', 'type' => 'TRUCK',
                'branch' => 'DEMO-JKT', 'workshop' => 'DEMO-JKT-WS2', 'axles' => 2, 'wheels' => 6,
                'year' => 2022, 'month' => 9, 'odometer' => 118450, 'fuel' => 'DIESEL', 'transmission' => 'MANUAL',
            ],
            'BDG-VAN-01' => [
                'registration' => 'D 1472 DME', 'model' => 'GRAN-MAX', 'type' => 'VAN',
                'branch' => 'DEMO-BDG', 'workshop' => 'DEMO-BDG-WS1', 'axles' => 2, 'wheels' => 4,
                'year' => 2024, 'month' => 2, 'odometer' => 18400, 'fuel' => 'GASOLINE', 'transmission' => 'MANUAL',
            ],
            'BDG-TRUCK-01' => [
                'registration' => 'D 9201 DME', 'model' => 'CANTER', 'type' => 'TRUCK',
                'branch' => 'DEMO-BDG', 'workshop' => 'DEMO-BDG-WS2', 'axles' => 3, 'wheels' => 10,
                'year' => 2021, 'month' => 11, 'odometer' => 162300, 'fuel' => 'DIESEL', 'transmission' => 'MANUAL',
            ],
        ];

        $vehicles = [];
        foreach ($definitions as $key => $definition) {
            $master = $models[$definition['model']];
            $serialNumber = array_search($key, array_keys($definitions), true) + 1;
            $vehicles[$key] = Vehicle::query()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'registration_number' => $definition['registration']],
                [
                    'branch_id' => $organization['branches'][$definition['branch']]->id,
                    'default_workshop_id' => $organization['workshops'][$definition['workshop']]->id,
                    'vehicle_category_id' => $master['category']->id,
                    'vehicle_brand_id' => $master['brand']->id,
                    'vehicle_model_id' => $master['model']->id,
                    'brand' => $master['brand']->name,
                    'model' => $master['model']->name,
                    'vehicle_type' => $definition['type'],
                    'vin' => 'D3M0'.str_pad((string) $serialNumber, 13, '0', STR_PAD_LEFT),
                    'chassis_number' => 'DEMO-CHS-'.$key,
                    'engine_number' => 'DEMO-ENG-'.$key,
                    'year' => $definition['year'],
                    'purchase_month' => $definition['month'],
                    'purchase_year' => $definition['year'],
                    'fuel_type' => $definition['fuel'],
                    'transmission_type' => $definition['transmission'],
                    'current_odometer' => $definition['odometer'],
                    'axle_count' => $definition['axles'],
                    'wheel_count' => $definition['wheels'],
                    'status' => 'ACTIVE',
                    'operational_status' => 'AVAILABLE',
                ]
            );
        }

        return $vehicles;
    }

    /**
     * @param  array<string, mixed>  $organization
     * @param  array<string, array{brand: VehicleBrand, model: VehicleModelMaster, category: VehicleCategory}>  $models
     * @return array{products: array<string, Product>, costs: array<string, int>, types: array<string, string>}
     */
    private function seedProducts(array $organization, array $models): array
    {
        $categories = ProductCategory::query()->whereNull('tenant_id')->whereIn('code', [
            'PC-SPAREPART', 'PC-CONSUMABLE', 'PC-RIM', 'PC-TIRE', 'PC-TOOL', 'PC-EQUIPMENT',
        ])->get()->keyBy('code');
        $uoms = Uom::query()->whereNull('tenant_id')->whereIn('code', ['PCS', 'LTR', 'KG'])->get()->keyBy('code');
        foreach (['PC-SPAREPART', 'PC-CONSUMABLE', 'PC-RIM', 'PC-TIRE', 'PC-TOOL', 'PC-EQUIPMENT'] as $code) {
            if (! $categories->has($code)) {
                throw new LogicException("Product category {$code} has not been seeded.");
            }
        }
        foreach (['PCS', 'LTR', 'KG'] as $code) {
            if (! $uoms->has($code)) {
                throw new LogicException("Unit of measure {$code} has not been seeded.");
            }
        }

        $catalog = ['products' => [], 'costs' => [], 'types' => []];
        $jktBin = $organization['default_bins']['DEMO-JKT-CWH'];
        $taxonomy = fn (string $group, string $category): array => $this->classification($group, $category);

        $spareParts = [
            ['key' => 'SP-001', 'name' => 'Front Disc Brake Pad Set', 'brand' => 'Akebono', 'part' => 'DEMO-BRK-001', 'type' => 'GENUINE', 'model' => 'AVANZA', 'classification' => ['CG-BRAKE', 'DISC_BRAKE'], 'cost' => 385000],
            ['key' => 'SP-002', 'name' => 'Rear Disc Brake Pad Set', 'brand' => 'Advics', 'part' => 'DEMO-BRK-002', 'type' => 'OEM', 'model' => 'INNOVA', 'classification' => ['CG-BRAKE', 'DISC_BRAKE'], 'cost' => 525000],
            ['key' => 'SP-003', 'name' => 'Engine Oil Filter 4JJ1', 'brand' => 'Denso', 'part' => 'DEMO-FLT-001', 'type' => 'GENUINE', 'model' => 'ELF-NMR', 'classification' => ['CG-ENGINE-LUBE', 'OIL_FILTER'], 'cost' => 145000],
            ['key' => 'SP-004', 'name' => 'Engine Oil Filter 4P10', 'brand' => 'Sakura', 'part' => 'DEMO-FLT-002', 'type' => 'AFTERMARKET', 'model' => 'CANTER', 'classification' => ['CG-ENGINE-LUBE', 'OIL_FILTER'], 'cost' => 118000],
            ['key' => 'SP-005', 'name' => 'Alternator Assembly 24V', 'brand' => 'Bosch', 'part' => 'DEMO-ALT-001', 'type' => 'OEM', 'model' => 'GIGA', 'classification' => ['CG-ELEC', 'CHARGING'], 'cost' => 2450000],
            ['key' => 'SP-006', 'name' => 'Starter Motor 24V', 'brand' => 'Mitsuba', 'part' => 'DEMO-STR-001', 'type' => 'OES', 'model' => 'DUTRO', 'classification' => ['CG-ELEC', 'CHARGING'], 'cost' => 1980000],
            ['key' => 'SP-007', 'name' => 'Clutch Disc and Cover Set', 'brand' => 'Exedy', 'part' => 'DEMO-CLT-001', 'type' => 'GENUINE', 'model' => 'ELF-NMR', 'classification' => ['CG-CLUTCH', 'CLUTCH_DISC_ASSEMBLY'], 'cost' => 1850000],
            ['key' => 'SP-008', 'name' => 'Clutch Release Bearing', 'brand' => 'NSK', 'part' => 'DEMO-CLT-002', 'type' => 'AFTERMARKET', 'model' => 'CANTER', 'classification' => ['CG-CLUTCH', 'CLUTCH_DISC_ASSEMBLY'], 'cost' => 425000],
            ['key' => 'SP-009', 'name' => 'Front Brake Rotor Pair', 'brand' => 'Brembo', 'part' => 'DEMO-BRK-003', 'type' => 'AFTERMARKET', 'model' => 'GRAN-MAX', 'classification' => ['CG-BRAKE', 'DISC_BRAKE'], 'cost' => 1120000],
            ['key' => 'SP-010', 'name' => 'Engine Oil Filter Hino J08E', 'brand' => 'Fleetguard', 'part' => 'DEMO-FLT-003', 'type' => 'OEM', 'model' => 'RK8', 'classification' => ['CG-ENGINE-LUBE', 'OIL_FILTER'], 'cost' => 215000],
        ];
        foreach ($spareParts as $definition) {
            $product = $this->makeProduct(
                $definition['name'], 'SPARE_PART', $categories['PC-SPAREPART']->id, $uoms['PCS']->id, $jktBin,
                $definition['brand'], false, $taxonomy(...$definition['classification']),
                [
                    'part_number' => $definition['part'],
                    'part_type' => $definition['type'],
                    'compatibilities' => $this->fitment($models[$definition['model']]),
                ]
            );
            $this->addProduct($catalog, $definition['key'], $product, $definition['cost'], 'SPARE_PART');
        }

        $storageRequirementId = StorageRequirement::query()->whereNull('tenant_id')->where('code', 'FLAMMABLE_STORAGE')->firstOrFail()->id;
        $consumables = [
            ['key' => 'CS-001', 'name' => 'Engine Oil 10W-40 Semi-Synthetic', 'brand' => 'Pertamina Fastron', 'uom' => 'LTR', 'classification' => ['CG-ENGINE-LUBE', 'ENGINE_LUBRICANT'], 'cost' => 78000, 'spec' => ['track_expiry' => false, 'is_hazardous' => false]],
            ['key' => 'CS-002', 'name' => 'Diesel Engine Oil 15W-40', 'brand' => 'Shell Rimula', 'uom' => 'LTR', 'classification' => ['CG-ENGINE-LUBE', 'ENGINE_LUBRICANT'], 'cost' => 82000, 'spec' => ['track_expiry' => false, 'is_hazardous' => false]],
            ['key' => 'CS-003', 'name' => 'Automatic Transmission Fluid ATF', 'brand' => 'Toyota Genuine', 'uom' => 'LTR', 'classification' => ['CG-ENGINE-LUBE', 'ENGINE_LUBRICANT'], 'cost' => 95000, 'spec' => ['track_expiry' => false, 'is_hazardous' => false]],
            ['key' => 'CS-004', 'name' => 'Ready-Mix Long-Life Coolant', 'brand' => 'Toyota Genuine', 'uom' => 'LTR', 'classification' => ['CG-ENGINE-COOL', 'COOLANT'], 'cost' => 68000, 'spec' => ['track_expiry' => true, 'shelf_life_value' => 36, 'shelf_life_unit' => 'MONTHS', 'is_hazardous' => false]],
            ['key' => 'CS-005', 'name' => 'DOT 4 Brake Fluid', 'brand' => 'Bosch', 'uom' => 'LTR', 'classification' => ['CG-BRAKE', 'CHEMICAL'], 'cost' => 115000, 'spec' => ['track_expiry' => true, 'shelf_life_value' => 24, 'shelf_life_unit' => 'MONTHS', 'is_hazardous' => false]],
            ['key' => 'CS-006', 'name' => 'Lithium Multipurpose Grease', 'brand' => 'Shell Gadus', 'uom' => 'KG', 'classification' => ['CG-ENGINE-LUBE', 'GREASE'], 'cost' => 145000, 'spec' => ['track_expiry' => false, 'is_hazardous' => false]],
            ['key' => 'CS-007', 'name' => 'High-Temperature Bearing Grease', 'brand' => 'Mobil', 'uom' => 'KG', 'classification' => ['CG-ENGINE-LUBE', 'GREASE'], 'cost' => 185000, 'spec' => ['track_expiry' => false, 'is_hazardous' => false]],
            ['key' => 'CS-008', 'name' => 'Brake and Parts Cleaner Aerosol', 'brand' => 'CRC', 'uom' => 'PCS', 'classification' => ['CG-BRAKE', 'CHEMICAL'], 'cost' => 42000, 'spec' => ['track_expiry' => false, 'is_hazardous' => true]],
            ['key' => 'CS-009', 'name' => 'Workshop Degreaser Concentrate', 'brand' => 'Mitra Chem', 'uom' => 'LTR', 'classification' => ['CG-BRAKE', 'CHEMICAL'], 'cost' => 56000, 'spec' => ['track_expiry' => false, 'is_hazardous' => false]],
            ['key' => 'CS-010', 'name' => 'Diesel Exhaust Fluid (AdBlue)', 'brand' => 'Astra Otoparts', 'uom' => 'LTR', 'classification' => ['CG-ENGINE-LUBE', 'ENGINE_LUBRICANT'], 'cost' => 12000, 'spec' => ['track_expiry' => true, 'shelf_life_value' => 18, 'shelf_life_unit' => 'MONTHS', 'is_hazardous' => false]],
        ];
        foreach ($consumables as $definition) {
            $spec = $definition['spec'];
            if ($spec['is_hazardous'] ?? false) {
                $spec['storage_requirement_ids'] = [$storageRequirementId];
            }
            $product = $this->makeProduct(
                $definition['name'], 'CONSUMABLE', $categories['PC-CONSUMABLE']->id, $uoms[$definition['uom']]->id, $jktBin,
                $definition['brand'], false, $taxonomy(...$definition['classification']), $spec
            );
            $this->addProduct($catalog, $definition['key'], $product, $definition['cost'], 'CONSUMABLE');
        }

        $rimDefinitions = [
            ['model' => 'AVANZA', 'name' => 'Alloy Wheel 15x6 4x100 Avanza', 'brand' => 'Enkei', 'rim_type' => 'ALLOY', 'diameter' => 15, 'width' => 6, 'bolts' => 4, 'pcd' => 100, 'center' => 54.1, 'offset' => 45, 'material' => 'Aluminium Alloy', 'tire_sizes' => ['185/65R15'], 'cost' => 2350000],
            ['model' => 'INNOVA', 'name' => 'Alloy Wheel 17x7 6x139.7 Innova', 'brand' => 'Rays', 'rim_type' => 'ALLOY', 'diameter' => 17, 'width' => 7, 'bolts' => 6, 'pcd' => 139.7, 'center' => 106.1, 'offset' => 30, 'material' => 'Aluminium Alloy', 'tire_sizes' => ['215/60R17'], 'cost' => 3650000],
            ['model' => 'GRAN-MAX', 'name' => 'Steel Wheel 13x5 4x114.3 Gran Max', 'brand' => 'Daihatsu', 'rim_type' => 'STEEL', 'diameter' => 13, 'width' => 5, 'bolts' => 4, 'pcd' => 114.3, 'center' => 66.1, 'offset' => 45, 'material' => 'Steel', 'tire_sizes' => ['165/80R13'], 'cost' => 675000],
            ['model' => 'TERIOS', 'name' => 'Alloy Wheel 16x6 5x114.3 Terios', 'brand' => 'Enkei', 'rim_type' => 'ALLOY', 'diameter' => 16, 'width' => 6, 'bolts' => 5, 'pcd' => 114.3, 'center' => 66.1, 'offset' => 38, 'material' => 'Aluminium Alloy', 'tire_sizes' => ['215/65R16'], 'cost' => 2850000],
            ['model' => 'ELF-NMR', 'name' => 'Truck Steel Wheel 16x5.5 6x222.25 Elf NMR', 'brand' => 'Topy', 'rim_type' => 'STEEL', 'diameter' => 16, 'width' => 5.5, 'bolts' => 6, 'pcd' => 222.25, 'center' => 164, 'offset' => 135, 'material' => 'Steel', 'tire_sizes' => ['7.50R16'], 'cost' => 1850000],
            ['model' => 'GIGA', 'name' => 'Truck Steel Wheel 22.5x8.25 10x335 Isuzu Giga', 'brand' => 'Accuride', 'rim_type' => 'STEEL', 'diameter' => 22.5, 'width' => 8.25, 'bolts' => 10, 'pcd' => 335, 'center' => 281, 'offset' => 168, 'material' => 'Steel', 'tire_sizes' => ['295/80R22.5'], 'cost' => 4250000],
            ['model' => 'CANTER', 'name' => 'Truck Steel Wheel 16x5.5 6x222.25 Canter', 'brand' => 'Topy', 'rim_type' => 'STEEL', 'diameter' => 16, 'width' => 5.5, 'bolts' => 6, 'pcd' => 222.25, 'center' => 164, 'offset' => 135, 'material' => 'Steel', 'tire_sizes' => ['7.50R16'], 'cost' => 1825000],
            ['model' => 'FIGHTER', 'name' => 'Truck Steel Wheel 22.5x8.25 10x335 Fighter', 'brand' => 'Accuride', 'rim_type' => 'STEEL', 'diameter' => 22.5, 'width' => 8.25, 'bolts' => 10, 'pcd' => 335, 'center' => 281, 'offset' => 168, 'material' => 'Steel', 'tire_sizes' => ['11R22.5'], 'cost' => 4380000],
            ['model' => 'DUTRO', 'name' => 'Truck Steel Wheel 16x5.5 6x222.25 Dutro', 'brand' => 'Hino', 'rim_type' => 'STEEL', 'diameter' => 16, 'width' => 5.5, 'bolts' => 6, 'pcd' => 222.25, 'center' => 164, 'offset' => 135, 'material' => 'Steel', 'tire_sizes' => ['7.50R16'], 'cost' => 1875000],
            ['model' => 'RK8', 'name' => 'Bus Steel Wheel 22.5x8.25 10x335 Hino RK8', 'brand' => 'Accuride', 'rim_type' => 'STEEL', 'diameter' => 22.5, 'width' => 8.25, 'bolts' => 10, 'pcd' => 335, 'center' => 281, 'offset' => 168, 'material' => 'Steel', 'tire_sizes' => ['295/80R22.5'], 'cost' => 4450000],
        ];
        foreach ($rimDefinitions as $index => $definition) {
            $product = $this->makeProduct(
                $definition['name'], 'RIM', $categories['PC-RIM']->id, $uoms['PCS']->id, $jktBin,
                $definition['brand'], true,
                $taxonomy('CG-TYRE', $definition['rim_type'] === 'ALLOY' ? 'ALLOY_RIM' : 'STEEL_RIM'),
                [
                    'model' => 'DEMO-RIM-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                    'rim_type' => $definition['rim_type'],
                    'diameter_inch' => $definition['diameter'],
                    'width_inch' => $definition['width'],
                    'bolt_holes' => $definition['bolts'],
                    'pcd_mm' => $definition['pcd'],
                    'center_bore_mm' => $definition['center'],
                    'offset_mm' => $definition['offset'],
                    'material' => $definition['material'],
                    'max_load_kg' => $definition['diameter'] > 20 ? 3550 : null,
                    'compatible_tire_sizes' => $definition['tire_sizes'],
                    'compatibilities' => $this->fitment($models[$definition['model']]),
                ]
            );
            $key = 'RIM-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $this->addProduct($catalog, $key, $product, $definition['cost'], 'RIM');
            $catalog['rim_products_by_model'][$definition['model']] = $product;
            $catalog['rim_costs_by_model'][$definition['model']] = $definition['cost'];
        }

        $loadIndices = TireLoadIndex::query()->whereNull('tenant_id')->whereIn('code', ['92', '146', '152'])->get()->keyBy('code');
        $speedRatings = TireSpeedRating::query()->whereNull('tenant_id')->whereIn('code', ['T', 'L', 'M'])->get()->keyBy('code');
        $plyRatings = TirePlyRating::query()->whereNull('tenant_id')->whereIn('code', ['16PR', '14PR'])->get()->keyBy('code');
        foreach (['92', '146', '152'] as $code) {
            if (! $loadIndices->has($code)) {
                throw new LogicException("Tire load index {$code} has not been seeded.");
            }
        }
        foreach (['T', 'L', 'M'] as $code) {
            if (! $speedRatings->has($code)) {
                throw new LogicException("Tire speed rating {$code} has not been seeded.");
            }
        }
        foreach (['16PR', '14PR'] as $code) {
            if (! $plyRatings->has($code)) {
                throw new LogicException("Tire ply rating {$code} has not been seeded.");
            }
        }

        $tireDefinitions = [
            ['key' => 'TIRE-CAR-01', 'name' => 'Passenger Tire 185/65R15 Touring', 'brand' => 'Bridgestone', 'group' => 'CAR', 'pattern' => 'Turanza T005A', 'width' => 185, 'aspect' => 65, 'rim' => 15, 'load' => '92', 'speed' => 'T', 'cost' => 925000, 'tread' => 8],
            ['key' => 'TIRE-CAR-02', 'name' => 'Passenger Tire 195/65R15 Eco', 'brand' => 'Michelin', 'group' => 'CAR', 'pattern' => 'Energy XM2+', 'width' => 195, 'aspect' => 65, 'rim' => 15, 'load' => '92', 'speed' => 'T', 'cost' => 1080000, 'tread' => 8],
            ['key' => 'TIRE-CAR-03', 'name' => 'Passenger Tire 205/55R16 Sport', 'brand' => 'Continental', 'group' => 'CAR', 'pattern' => 'UltraContact UC7', 'width' => 205, 'aspect' => 55, 'rim' => 16, 'load' => '92', 'speed' => 'M', 'cost' => 1475000, 'tread' => 8],
            ['key' => 'TIRE-CAR-04', 'name' => 'Passenger Tire 215/60R16 SUV', 'brand' => 'Bridgestone', 'group' => 'CAR', 'pattern' => 'Dueler H/T 684', 'width' => 215, 'aspect' => 60, 'rim' => 16, 'load' => '92', 'speed' => 'T', 'cost' => 1625000, 'tread' => 8],
            ['key' => 'TIRE-TRUCK-01', 'name' => 'Truck Tire 7.50R16 Regional', 'brand' => 'Bridgestone', 'group' => 'TRUCK_BUS', 'pattern' => 'R156', 'width' => 225, 'aspect' => 80, 'rim' => 16, 'load' => '146', 'speed' => 'L', 'ply' => '16PR', 'cost' => 2450000, 'tread' => 16],
            ['key' => 'TIRE-TRUCK-02', 'name' => 'Truck Tire 8.25R16 Mixed Service', 'brand' => 'Giti', 'group' => 'TRUCK_BUS', 'pattern' => 'GSR225', 'width' => 245, 'aspect' => 80, 'rim' => 16, 'load' => '146', 'speed' => 'L', 'ply' => '16PR', 'cost' => 2890000, 'tread' => 16],
            ['key' => 'TIRE-TRUCK-03', 'name' => 'Truck Tire 11R22.5 Highway', 'brand' => 'Michelin', 'group' => 'TRUCK_BUS', 'pattern' => 'X Multi Z', 'width' => 295, 'aspect' => 80, 'rim' => 22.5, 'load' => '152', 'speed' => 'M', 'ply' => '16PR', 'cost' => 4850000, 'tread' => 17],
            ['key' => 'TIRE-TRUCK-04', 'name' => 'Truck Tire 295/80R22.5 Drive', 'brand' => 'Bridgestone', 'group' => 'TRUCK_BUS', 'pattern' => 'M729', 'width' => 295, 'aspect' => 80, 'rim' => 22.5, 'load' => '152', 'speed' => 'L', 'ply' => '16PR', 'cost' => 4525000, 'tread' => 17],
            ['key' => 'TIRE-OTR-01', 'name' => 'OTR Tire 255/80R25 Earthmover', 'brand' => 'BKT', 'group' => 'OTR', 'pattern' => 'Earthmax SR 22', 'width' => 255, 'aspect' => 80, 'rim' => 25, 'load' => '152', 'speed' => 'L', 'ply' => '14PR', 'cost' => 18500000, 'tread' => 28],
            ['key' => 'TIRE-OTR-02', 'name' => 'OTR Tire 275/80R25 Loader', 'brand' => 'Michelin', 'group' => 'OTR', 'pattern' => 'XHA2', 'width' => 275, 'aspect' => 80, 'rim' => 25, 'load' => '152', 'speed' => 'L', 'ply' => '16PR', 'cost' => 24750000, 'tread' => 30],
        ];
        foreach ($tireDefinitions as $definition) {
            $load = $loadIndices[$definition['load']];
            $spec = [
                'vehicle_group' => $definition['group'],
                'pattern_name' => $definition['pattern'],
                'width_mm' => $definition['width'],
                'aspect_ratio_percent' => $definition['aspect'],
                'construction_type' => 'RADIAL',
                'rim_diameter_inch' => $definition['rim'],
                'tire_type' => 'TUBELESS',
                'single_load_index_id' => $load->id,
                'speed_rating_id' => $speedRatings[$definition['speed']]->id,
            ];
            if ($definition['group'] !== 'CAR') {
                $spec['dual_load_index_id'] = $load->id;
                $spec['ply_rating_id'] = $plyRatings[$definition['ply']]->id;
            }
            $typeCategory = $definition['group'] === 'CAR' ? 'PASSENGER_TIRE' : 'TRUCK_TIRE';
            $product = $this->makeProduct(
                $definition['name'], 'TIRE', $categories['PC-TIRE']->id, $uoms['PCS']->id, $jktBin,
                $definition['brand'], true, $taxonomy('CG-TYRE', $typeCategory), $spec, $definition['tread']
            );
            $this->addProduct($catalog, $definition['key'], $product, $definition['cost'], 'TIRE');
            $catalog['tire_groups'][$definition['key']] = $definition['group'];
        }

        $toolTypeIds = ToolType::query()->whereNull('tenant_id')->whereIn('code', [
            'HAND_TOOL', 'POWER_TOOL', 'MEASURING_TOOL', 'DIAGNOSTIC_TOOL', 'LIFTING_TOOL',
        ])->get()->keyBy('code');
        $equipmentTypeIds = EquipmentType::query()->whereNull('tenant_id')->whereIn('code', [
            'LIFTING', 'TIRE_SERVICE', 'WHEEL_ALIGNMENT', 'COMPRESSOR', 'DIAGNOSTIC',
            'WELDING', 'CLEANING', 'LUBRICATION', 'WORKSHOP_MACHINERY',
        ])->get()->keyBy('code');
        $toolDefinitions = [
            ['name' => 'Combination Spanner Set 8-24mm', 'brand' => 'Tekiro', 'type' => 'HAND_TOOL', 'cost' => 485000, 'serial' => false],
            ['name' => 'Digital Torque Wrench 40-200Nm', 'brand' => 'Toptul', 'type' => 'MEASURING_TOOL', 'cost' => 2850000, 'serial' => true],
            ['name' => 'Cordless Impact Wrench 1/2-inch', 'brand' => 'Makita', 'type' => 'POWER_TOOL', 'cost' => 3750000, 'serial' => true],
            ['name' => 'Heavy Duty Impact Wrench 1-inch', 'brand' => 'Ingersoll Rand', 'type' => 'POWER_TOOL', 'cost' => 13800000, 'serial' => true],
            ['name' => 'Digital Multimeter Automotive', 'brand' => 'Fluke', 'type' => 'MEASURING_TOOL', 'cost' => 1950000, 'serial' => true],
            ['name' => 'OBD-II Diagnostic Scanner', 'brand' => 'Launch', 'type' => 'DIAGNOSTIC_TOOL', 'cost' => 8750000, 'serial' => true],
            ['name' => 'Hydraulic Floor Jack 3 Ton', 'brand' => 'Kennedy', 'type' => 'LIFTING_TOOL', 'cost' => 2250000, 'serial' => false],
            ['name' => 'Pneumatic Grease Gun', 'brand' => 'Lincoln', 'type' => 'POWER_TOOL', 'cost' => 3250000, 'serial' => true],
            ['name' => 'Digital Tyre Pressure Gauge', 'brand' => 'Michelin', 'type' => 'MEASURING_TOOL', 'cost' => 650000, 'serial' => false],
            ['name' => 'Heavy Vehicle Wheel Nut Wrench', 'brand' => 'Toptul', 'type' => 'HAND_TOOL', 'cost' => 1250000, 'serial' => false],
        ];
        foreach ($toolDefinitions as $index => $definition) {
            if (! $toolTypeIds->has($definition['type'])) {
                throw new LogicException("Tool type {$definition['type']} has not been seeded.");
            }
            $product = $this->makeProduct(
                $definition['name'], 'TOOL', $categories['PC-TOOL']->id, $uoms['PCS']->id, $jktBin,
                $definition['brand'], $definition['serial'], null,
                [
                    'model' => 'DEMO-TOOL-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT),
                    'tool_type_id' => $toolTypeIds[$definition['type']]->id,
                    'checkout_required' => $index > 1,
                    'calibration_required' => $definition['type'] === 'MEASURING_TOOL',
                    'calibration_interval_value' => $definition['type'] === 'MEASURING_TOOL' ? 12 : null,
                    'calibration_interval_unit' => $definition['type'] === 'MEASURING_TOOL' ? 'MONTHS' : null,
                    'maintenance_required' => in_array($definition['type'], ['POWER_TOOL', 'LIFTING_TOOL'], true),
                    'maintenance_interval_value' => in_array($definition['type'], ['POWER_TOOL', 'LIFTING_TOOL'], true) ? 6 : null,
                    'maintenance_interval_unit' => in_array($definition['type'], ['POWER_TOOL', 'LIFTING_TOOL'], true) ? 'MONTHS' : null,
                ]
            );
            $this->addProduct($catalog, 'TOOL-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT), $product, $definition['cost'], 'TOOL');
        }

        $equipmentDefinitions = [
            ['name' => 'Two-Post Vehicle Lift 4.0T', 'brand' => 'Rotary', 'model' => 'SPOA10', 'type' => 'LIFTING', 'power' => 'HYDRAULIC', 'rating' => 2.2, 'unit' => 'KW', 'capacity' => 4000, 'cost' => 142000000],
            ['name' => 'Truck Tyre Changer 26-inch', 'brand' => 'Hofmann', 'model' => 'Monty 4400', 'type' => 'TIRE_SERVICE', 'power' => 'ELECTRIC', 'rating' => 2.5, 'unit' => 'KW', 'capacity' => 150, 'cost' => 185000000],
            ['name' => 'Computer Wheel Alignment System', 'brand' => 'Hunter', 'model' => 'HawkEye Elite', 'type' => 'WHEEL_ALIGNMENT', 'power' => 'ELECTRIC', 'rating' => 1.8, 'unit' => 'KW', 'capacity' => null, 'cost' => 285000000],
            ['name' => 'Screw Air Compressor 10HP', 'brand' => 'Atlas Copco', 'model' => 'G7', 'type' => 'COMPRESSOR', 'power' => 'ELECTRIC', 'rating' => 7.5, 'unit' => 'KW', 'capacity' => 500, 'cost' => 98500000],
            ['name' => 'Heavy Vehicle Diagnostic Tablet', 'brand' => 'Bosch', 'model' => 'KTS Truck', 'type' => 'DIAGNOSTIC', 'power' => 'ELECTRIC', 'rating' => 0.2, 'unit' => 'KW', 'capacity' => null, 'cost' => 67500000],
            ['name' => 'MIG Welding Machine 350A', 'brand' => 'Lincoln Electric', 'model' => 'Power MIG 350', 'type' => 'WELDING', 'power' => 'ELECTRIC', 'rating' => 12, 'unit' => 'KW', 'capacity' => null, 'cost' => 42500000],
            ['name' => 'High Pressure Parts Washer', 'brand' => 'Karcher', 'model' => 'HDS 8/18', 'type' => 'CLEANING', 'power' => 'ELECTRIC', 'rating' => 6, 'unit' => 'KW', 'capacity' => 80, 'cost' => 78500000],
            ['name' => 'Automatic Oil Dispensing System', 'brand' => 'Graco', 'model' => 'LD Series', 'type' => 'LUBRICATION', 'power' => 'PNEUMATIC', 'rating' => null, 'unit' => null, 'capacity' => 200, 'cost' => 38500000],
            ['name' => 'Workshop Exhaust Extraction System', 'brand' => 'Nederman', 'model' => 'Fume Eliminator', 'type' => 'WORKSHOP_MACHINERY', 'power' => 'ELECTRIC', 'rating' => 3.0, 'unit' => 'KW', 'capacity' => 1200, 'cost' => 52500000],
            ['name' => 'Mobile Column Lift Set 4x7.5T', 'brand' => 'Stertil-Koni', 'model' => 'ST 1075', 'type' => 'LIFTING', 'power' => 'ELECTRIC', 'rating' => 4.0, 'unit' => 'KW', 'capacity' => 30000, 'cost' => 385000000],
        ];
        foreach ($equipmentDefinitions as $index => $definition) {
            if (! $equipmentTypeIds->has($definition['type'])) {
                throw new LogicException("Equipment type {$definition['type']} has not been seeded.");
            }
            $product = $this->makeProduct(
                $definition['name'], 'EQUIPMENT', $categories['PC-EQUIPMENT']->id, $uoms['PCS']->id, $jktBin,
                $definition['brand'], true, null,
                [
                    'model' => $definition['model'],
                    'equipment_type_id' => $equipmentTypeIds[$definition['type']]->id,
                    'power_source' => $definition['power'],
                    'power_rating_value' => $definition['rating'],
                    'power_rating_unit' => $definition['unit'],
                    'capacity_value' => $definition['capacity'],
                    'maintenance_required' => true,
                    'maintenance_interval_value' => 6,
                    'maintenance_interval_unit' => 'MONTHS',
                    'inspection_required' => true,
                    'inspection_interval_value' => 12,
                    'inspection_interval_unit' => 'MONTHS',
                    'calibration_required' => false,
                    'certification_required' => $definition['type'] === 'LIFTING',
                    'certification_type' => $definition['type'] === 'LIFTING' ? 'Annual lifting equipment inspection' : null,
                ]
            );
            $this->addProduct($catalog, 'EQUIPMENT-'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT), $product, $definition['cost'], 'EQUIPMENT');
        }

        $counts = array_count_values($catalog['types']);
        foreach (['SPARE_PART', 'CONSUMABLE', 'RIM', 'TIRE', 'TOOL', 'EQUIPMENT'] as $itemType) {
            if (($counts[$itemType] ?? 0) < 10) {
                throw new LogicException("Demo catalog contains fewer than 10 {$itemType} products.");
            }
        }

        return $catalog;
    }

    /**
     * @param  array<string, mixed>|null  $classification
     */
    private function makeProduct(
        string $name,
        string $type,
        string $productCategoryId,
        string $uomId,
        string $binId,
        string $brand,
        bool $trackSerial,
        ?array $classification,
        array $spec,
        ?float $referenceTreadDepth = null
    ): Product {
        $existing = Product::query()->where('tenant_id', $this->tenant->id)->where('name', $name)->first();
        if ($existing) {
            return $existing;
        }

        $input = [
            'name' => $name,
            'product_type' => $type,
            'product_category_id' => $productCategoryId,
            'uom_id' => $uomId,
            'default_storage_bin_id' => $binId,
            'brand' => $brand,
            'track_serial_number' => $trackSerial,
            'spec' => $spec,
        ];
        if ($type === 'CONSUMABLE') {
            $input['track_batch'] = true;
        }
        if ($referenceTreadDepth !== null) {
            $input['reference_tread_depth_mm'] = $referenceTreadDepth;
        }
        if ($classification !== null) {
            $input += $classification;
        }

        return app(ProductCreationService::class)->createFromInput($this->tenant->id, $input);
    }

    /** @return array{component_group_id: string, component_category_id: string} */
    private function classification(string $groupCode, string $categoryCode): array
    {
        $group = ComponentGroup::query()->whereNull('tenant_id')->where('code', $groupCode)->firstOrFail();
        $category = ComponentCategory::query()
            ->whereNull('tenant_id')->where('component_group_id', $group->id)->where('code', $categoryCode)->firstOrFail();

        return ['component_group_id' => $group->id, 'component_category_id' => $category->id];
    }

    /**
     * @param  array{brand: VehicleBrand, model: VehicleModelMaster, category: VehicleCategory}  $model
     * @return list<array{vehicle_brand_id: string, vehicle_model_id: string, vehicle_category_id: string}>
     */
    private function fitment(array $model): array
    {
        return [[
            'vehicle_brand_id' => $model['brand']->id,
            'vehicle_model_id' => $model['model']->id,
            'vehicle_category_id' => $model['category']->id,
        ]];
    }

    /**
     * @param  array<string, mixed>  $catalog
     */
    private function addProduct(array &$catalog, string $key, Product $product, int $cost, string $type): void
    {
        $catalog['products'][$key] = $product;
        $catalog['costs'][$key] = $cost;
        $catalog['types'][$key] = $type;
    }

    /**
     * @param  array<string, User>  $accounts
     * @return array<string, WheelConfigurationMaster>
     */
    private function seedWheelConfigurations(User $actor): array
    {
        $service = app(WheelConfigurationMasterService::class);
        $definitions = [
            'PASSENGER_CAR' => ['vehicle_type' => 'PASSENGER_CAR', 'front_axles' => [1], 'rear_axles' => [1], 'spare_tires' => 1],
            'VAN' => ['vehicle_type' => 'VAN', 'front_axles' => [1], 'rear_axles' => [1], 'spare_tires' => 0],
            'TRUCK_2_AXLE' => ['vehicle_type' => 'TRUCK', 'truck_configuration_type' => 'NON_TRAILER', 'front_axles' => [1], 'rear_axles' => [2], 'spare_tires' => 0],
            'TRUCK_3_AXLE' => ['vehicle_type' => 'TRUCK', 'truck_configuration_type' => 'NON_TRAILER', 'front_axles' => [1], 'rear_axles' => [2, 2], 'spare_tires' => 0],
            'BUS' => ['vehicle_type' => 'BUS', 'front_axles' => [1], 'rear_axles' => [2], 'spare_tires' => 0],
            'FORKLIFT' => ['vehicle_type' => 'FORKLIFT', 'front_axles' => [1], 'rear_axles' => [1], 'spare_tires' => 0],
            'HEAVY_EQUIPMENT' => ['vehicle_type' => 'HEAVY_EQUIPMENT', 'front_axles' => [1], 'rear_axles' => [1], 'spare_tires' => 0],
        ];

        $masters = [];
        foreach ($definitions as $key => $input) {
            $preview = $service->preview($this->tenant->id, $input);
            $masters[$key] = $preview['duplicate']
                ? WheelConfigurationMaster::query()->findOrFail($preview['duplicate']['id'])
                : $service->create($this->tenant->id, $input + ['config_code' => $preview['configuration']['config_code']], $actor->id)['master'];
        }

        return $masters;
    }

    /**
     * @param  array<string, Vehicle>  $vehicles
     * @param  array<string, WheelConfigurationMaster>  $masters
     */
    private function mapVehicles(array $vehicles, array $masters, User $actor): void
    {
        $keys = [
            'JKT-CAR-01' => 'PASSENGER_CAR',
            'JKT-TRUCK-01' => 'TRUCK_2_AXLE',
            'BDG-VAN-01' => 'VAN',
            'BDG-TRUCK-01' => 'TRUCK_3_AXLE',
        ];
        $service = app(VehicleWheelConfigurationMappingService::class);
        foreach ($keys as $vehicleKey => $configurationKey) {
            $vehicle = $vehicles[$vehicleKey];
            $mapped = VehicleWheelConfigurationMapping::query()->where('vehicle_id', $vehicle->id)
                ->where('status', VehicleWheelConfigurationMapping::STATUS_ACTIVE)->exists();
            if (! $mapped) {
                $service->save($masters[$configurationKey], [$vehicle->id], [], [], $actor);
            }
        }
    }

    /** @return array<string, Partner> */
    private function seedVendors(): array
    {
        $definitions = [
            'SUPPLIER' => ['code' => 'DEMO-VND-UMUM', 'name' => 'PT Mitra Armada Supply', 'contact' => 'Dewi Lestari', 'phone' => '021-555-0182', 'terms' => 'NET_30'],
            'SPARE_PART_SUPPLIER' => ['code' => 'DEMO-VND-PART', 'name' => 'PT Suku Cadang Nusantara', 'contact' => 'Hendra Wijaya', 'phone' => '021-555-0245', 'terms' => 'NET_30'],
            'TIRE_SUPPLIER' => ['code' => 'DEMO-VND-TIRE', 'name' => 'CV Ban Prima Indonesia', 'contact' => 'Rudi Hartono', 'phone' => '022-555-0134', 'terms' => 'NET_14'],
            'EXTERNAL_WORKSHOP' => ['code' => 'DEMO-VND-EXTWS', 'name' => 'Bengkel Spesialis Diesel Mandiri', 'contact' => 'Agus Setiawan', 'phone' => '021-555-0327', 'terms' => 'NET_14'],
        ];

        $vendors = [];
        foreach ($definitions as $type => $definition) {
            $vendors[$type] = Partner::query()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'code' => $definition['code']],
                [
                    'name' => $definition['name'],
                    'partner_type' => $type,
                    'contact_name' => $definition['contact'],
                    'contact_phone' => $definition['phone'],
                    'payment_terms' => $definition['terms'],
                    'status' => 'ACTIVE',
                ]
            );
        }

        return $vendors;
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @param  array<string, mixed>  $organization
     * @return array<string, array<string, int>> product key => warehouse id => physical tire count
     */
    private function seedTires(array $catalog, array $organization): array
    {
        $tires = app(TireRegistrationService::class);
        $tireKeysByGroup = ['CAR' => [], 'TRUCK_BUS' => [], 'OTR' => []];
        foreach ($catalog['tire_groups'] as $productKey => $group) {
            $tireKeysByGroup[$group][] = $productKey;
        }

        $stock = [];
        foreach ($tireKeysByGroup as $group => $productKeys) {
            for ($unit = 0; $unit < 15; $unit++) {
                $productKey = $productKeys[$unit % count($productKeys)];
                $product = $catalog['products'][$productKey];
                $warehouseCode = $unit % 2 === 0 ? 'DEMO-JKT-CWH' : 'DEMO-BDG-CWH';
                $warehouse = $organization['warehouses'][$warehouseCode];
                $serial = DemoSerial::make('DEMO-EKOSISTEM|'.$group.'|'.$productKey.'|'.($unit + 1));
                $existing = Tire::query()->where('tenant_id', $this->tenant->id)->where('serial_number', $serial)->first();
                if (! $existing) {
                    $tires->register($this->tenant->id, [
                        'product_id' => $product->id,
                        'serial_number' => $serial,
                        'manufacturer' => $product->brand,
                        'manufacture_date_code' => sprintf('%02d%02d', (($unit + 1) % 52) + 1, 26),
                        'purchase_date' => now()->subDays(30 + $unit)->toDateString(),
                        'purchase_cost' => $catalog['costs'][$productKey],
                        'warranty_months' => $group === 'CAR' ? 60 : 24,
                        'warranty_km' => $group === 'CAR' ? 50000 : 100000,
                        'current_warehouse_id' => $warehouse->id,
                    ]);
                }
                $stock[$productKey][$warehouse->id] = ($stock[$productKey][$warehouse->id] ?? 0) + 1;
            }
        }

        return $stock;
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @param  array<string, array{brand: VehicleBrand, model: VehicleModelMaster, category: VehicleCategory}>  $models
     * @param  array<string, mixed>  $organization
     */
    private function seedRims(array $catalog, array $models, array $organization): void
    {
        $registration = app(RimRegistrationService::class);
        foreach ($models as $modelKey => $model) {
            $product = $catalog['rim_products_by_model'][$modelKey];
            $warehouseCode = in_array($model['category']->code, ['VC-PCAR', 'VC-VAN'], true) ? 'DEMO-JKT-CWH' : 'DEMO-BDG-CWH';
            for ($unit = 1; $unit <= 10; $unit++) {
                $serial = DemoSerial::make('DEMO-EKOSISTEM|RIM|'.$modelKey.'|'.$unit);
                $existing = ComponentAsset::query()->where('tenant_id', $this->tenant->id)->where('serial_number', $serial)->first();
                if ($existing) {
                    continue;
                }
                $asset = $registration->register($this->tenant->id, $product, [
                    'serial_number' => $serial,
                    'warehouse_id' => $organization['warehouses'][$warehouseCode]->id,
                    'purchase_date' => now()->subDays(45 + $unit)->toDateString(),
                ], null);
                $asset->update(['purchase_cost' => $catalog['rim_costs_by_model'][$modelKey]]);
            }
        }

        // The separate Rim master-data list is retained as a catalog of common dimensions.
        foreach ([
            ['code' => 'DEMO-RIM-CAR-15', 'brand' => 'Enkei', 'material' => 'Aluminium Alloy', 'width' => 6, 'diameter' => 15, 'holes' => 4, 'pcd' => 100, 'hub' => 54.1, 'offset' => 45],
            ['code' => 'DEMO-RIM-CAR-16', 'brand' => 'Rays', 'material' => 'Aluminium Alloy', 'width' => 6.5, 'diameter' => 16, 'holes' => 5, 'pcd' => 114.3, 'hub' => 66.1, 'offset' => 38],
            ['code' => 'DEMO-RIM-CAR-17', 'brand' => 'Toyota', 'material' => 'Aluminium Alloy', 'width' => 7, 'diameter' => 17, 'holes' => 6, 'pcd' => 139.7, 'hub' => 106.1, 'offset' => 30],
            ['code' => 'DEMO-RIM-VAN-13', 'brand' => 'Daihatsu', 'material' => 'Steel', 'width' => 5, 'diameter' => 13, 'holes' => 4, 'pcd' => 114.3, 'hub' => 66.1, 'offset' => 45],
            ['code' => 'DEMO-RIM-TRUCK-16A', 'brand' => 'Topy', 'material' => 'Steel', 'width' => 5.5, 'diameter' => 16, 'holes' => 6, 'pcd' => 222.25, 'hub' => 164, 'offset' => 135],
            ['code' => 'DEMO-RIM-TRUCK-16B', 'brand' => 'Topy', 'material' => 'Steel', 'width' => 6, 'diameter' => 16, 'holes' => 8, 'pcd' => 275, 'hub' => 221, 'offset' => 150],
            ['code' => 'DEMO-RIM-TRUCK-20', 'brand' => 'Accuride', 'material' => 'Steel', 'width' => 7.5, 'diameter' => 20, 'holes' => 10, 'pcd' => 285.75, 'hub' => 220, 'offset' => 152],
            ['code' => 'DEMO-RIM-TRUCK-22', 'brand' => 'Accuride', 'material' => 'Steel', 'width' => 8.25, 'diameter' => 22.5, 'holes' => 10, 'pcd' => 335, 'hub' => 281, 'offset' => 168],
            ['code' => 'DEMO-RIM-BUS-22', 'brand' => 'Accuride', 'material' => 'Steel', 'width' => 8.25, 'diameter' => 22.5, 'holes' => 10, 'pcd' => 335, 'hub' => 281, 'offset' => 168],
            ['code' => 'DEMO-RIM-OTR-25', 'brand' => 'Titan', 'material' => 'Steel', 'width' => 19.5, 'diameter' => 25, 'holes' => 20, 'pcd' => 335, 'hub' => 281, 'offset' => 200],
        ] as $definition) {
            Rim::query()->updateOrCreate(
                ['tenant_id' => $this->tenant->id, 'code' => $definition['code']],
                [
                    'product_id' => $catalog['products']['RIM-01']->id,
                    'brand' => $definition['brand'],
                    'material' => $definition['material'],
                    'width_inch' => $definition['width'],
                    'diameter_inch' => $definition['diameter'],
                    'disc_thickness_mm' => 10,
                    'offset_mm' => $definition['offset'],
                    'bolt_holes' => $definition['holes'],
                    'bolt_diameter_mm' => 14,
                    'pcd_mm' => $definition['pcd'],
                    'hub_hole_diameter_mm' => $definition['hub'],
                    'status' => 'ACTIVE',
                ]
            );
        }
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @param  array<string, array<string, int>>  $tireStock
     * @param  array<string, mixed>  $organization
     */
    private function seedOpeningStock(array $catalog, array $tireStock, array $organization, User $warehouseManager): void
    {
        $inventory = app(InventoryService::class);
        $warehouses = [
            $organization['warehouses']['DEMO-JKT-CWH'],
            $organization['warehouses']['DEMO-BDG-CWH'],
        ];
        foreach ($catalog['products'] as $key => $product) {
            $type = $catalog['types'][$key];
            if ($type === 'RIM') {
                continue;
            }
            foreach ($warehouses as $warehouseIndex => $warehouse) {
                if (StockMovement::query()->where('warehouse_id', $warehouse->id)->where('product_id', $product->id)->exists()) {
                    continue;
                }
                if ($type === 'TIRE') {
                    $quantity = $tireStock[$key][$warehouse->id] ?? 0;
                    if ($quantity < 1) {
                        continue;
                    }
                } else {
                    $quantity = match ($type) {
                        'SPARE_PART' => 5 + (($warehouseIndex + strlen($key)) % 5),
                        'CONSUMABLE' => 12 + (($warehouseIndex + strlen($key)) % 12),
                        'TOOL' => 1 + ($warehouseIndex % 2),
                        'EQUIPMENT' => 1,
                        default => 0,
                    };
                }
                $inventory->receive(
                    $warehouse, $product, $quantity, $catalog['costs'][$key], 'OPENING', null, null, $warehouseManager->id
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $organization
     * @param  array<string, array{brand: VehicleBrand, model: VehicleModelMaster, category: VehicleCategory}>  $models
     */
    private function seedWorkshopResources(array $organization, array $models): void
    {
        $categories = collect($models)->pluck('category')->unique('id')->pluck('id')->all();
        $workerTypes = WorkerType::query()->whereNull('tenant_id')->whereIn('code', ['LEAD_MECHANIC', 'MECHANIC', 'QC'])->get()->keyBy('code');

        foreach ($organization['workshops'] as $workshopCode => $workshop) {
            foreach ([
                ['code' => 'BAY-01', 'name' => 'General Service Bay 1', 'type' => 'GENERAL_SERVICE_BAY'],
                ['code' => 'BAY-02', 'name' => 'General Service Bay 2', 'type' => 'GENERAL_SERVICE_BAY'],
                ['code' => 'QC-01', 'name' => 'Quality Inspection Bay', 'type' => 'QC_BAY'],
            ] as $workspaceDefinition) {
                $workspace = Workspace::query()->updateOrCreate(
                    ['tenant_id' => $this->tenant->id, 'workshop_id' => $workshop->id, 'code' => $workshopCode.'-'.$workspaceDefinition['code']],
                    [
                        'name' => $workspaceDefinition['name'],
                        'workspace_type' => $workspaceDefinition['type'],
                        'capacity' => 1,
                        'capacity_unit' => 'vehicles',
                        'status' => 'AVAILABLE',
                    ]
                );
                $workspace->vehicleCategories()->syncWithoutDetaching($categories);
            }

            foreach ([
                ['suffix' => 'LM-01', 'name' => 'Budi Santoso', 'type' => 'LEAD_MECHANIC', 'rate' => 95000],
                ['suffix' => 'M-01', 'name' => 'Andi Pratama', 'type' => 'MECHANIC', 'rate' => 75000],
                ['suffix' => 'M-02', 'name' => 'Citra Wulandari', 'type' => 'MECHANIC', 'rate' => 72000],
                ['suffix' => 'QC-01', 'name' => 'Dewi Lestari', 'type' => 'QC', 'rate' => 80000],
            ] as $workerDefinition) {
                $employeeCode = $workshopCode.'-'.$workerDefinition['suffix'];
                Worker::query()->updateOrCreate(
                    ['tenant_id' => $this->tenant->id, 'employee_code' => $employeeCode],
                    [
                        'name' => $workerDefinition['name'],
                        'branch_id' => $workshop->branch_id,
                        'workshop_id' => $workshop->id,
                        'worker_type' => $workerDefinition['type'],
                        'worker_type_id' => $workerTypes->get($workerDefinition['type'])?->id,
                        'status' => 'ACTIVE',
                        'hourly_rate' => $workerDefinition['rate'],
                    ]
                );
            }
        }
    }

    /**
     * @param  array<string, mixed>  $catalog
     * @param  array<string, Partner>  $vendors
     * @param  array<string, mixed>  $organization
     */
    private function seedProcurement(array $catalog, array $vendors, array $organization, User $procurementOfficer): void
    {
        $note = '[DEMO-EKOSISTEM-PROCUREMENT] Bandung/Jakarta workshop replenishment.';
        if (PurchaseOrder::query()->where('tenant_id', $this->tenant->id)->where('notes', 'like', '[DEMO-EKOSISTEM-PROCUREMENT]%')->exists()) {
            return;
        }

        $warehouse = $organization['warehouses']['DEMO-JKT-CWH'];
        $lines = [
            ['product' => $catalog['products']['SP-001'], 'quantity' => 12, 'price' => 385000],
            ['product' => $catalog['products']['CS-001'], 'quantity' => 200, 'price' => 78000],
            ['product' => $catalog['products']['SP-004'], 'quantity' => 6, 'price' => 118000],
        ];

        $purchaseRequests = app(PurchaseRequestService::class);
        $purchaseRequest = $purchaseRequests->create($warehouse, [
            'source_type' => 'MANUAL',
            'priority' => 'MEDIUM',
            'notes' => $note,
        ], array_map(fn ($line) => [
            'product_id' => $line['product']->id,
            'requested_quantity' => $line['quantity'],
            'estimated_unit_price' => $line['price'],
        ], $lines), $procurementOfficer->id);
        $purchaseRequest = $purchaseRequests->transition($purchaseRequest, 'SUBMITTED');
        $purchaseRequest = $purchaseRequests->transition($purchaseRequest, 'UNDER_REVIEW');
        $purchaseRequest = $purchaseRequests->transition($purchaseRequest, 'APPROVED');

        $rfqService = app(RfqService::class);
        $rfq = $rfqService->create($warehouse, [], array_map(fn ($line) => [
            'product_id' => $line['product']->id,
            'quantity' => $line['quantity'],
        ], $lines), $purchaseRequest);
        $vendor = $vendors['SPARE_PART_SUPPLIER'];
        $rfq = $rfqService->inviteVendors($rfq, [$vendor->id]);
        $quotation = $rfqService->submitQuotation($rfq, $vendor, [
            'lead_time_days' => 7,
            'payment_terms' => 'NET_30',
        ], array_map(fn ($line) => [
            'product_id' => $line['product']->id,
            'quantity' => $line['quantity'],
            'unit_price' => $line['price'],
            'tax_percent' => 11,
        ], $lines), DemoQuotationDocument::make('PT Suku Cadang Nusantara'), $procurementOfficer->id);
        $quotation = $rfqService->selectVendor($quotation);

        $orderService = app(PurchaseOrderService::class);
        $order = $orderService->createFromQuotation($quotation, $warehouse, ['order_date' => now()->toDateString()], $procurementOfficer->id);
        $order = $orderService->transition($order, 'SUBMITTED');
        $order = $orderService->approve($order, $procurementOfficer->id);
        $order = $orderService->transition($order, 'ISSUED');
        $order->update(['notes' => $note]);

        $items = $order->items()->get()->keyBy('product_id');
        app(GoodsReceiptService::class)->post($order, $warehouse, array_map(fn ($line) => [
            'purchase_order_item_id' => $items[$line['product']->id]->id,
            'quantity_accepted' => $line['quantity'],
        ], $lines), $procurementOfficer->id, 'Full receipt for scheduled fleet maintenance.', [
            'mode' => 'NEW',
            'vendor_invoice_number' => 'INV-DEMO-EKOSISTEM-001',
            'vendor_invoice_date' => now()->toDateString(),
            'amount' => (string) $order->total,
            'terms_of_payment_days' => 30,
            'document' => DemoQuotationDocument::make(
                'INV-DEMO-EKOSISTEM-001', 'Demo supplier invoice', 'INV-DEMO-EKOSISTEM-001.pdf'
            ),
        ]);
    }
}
