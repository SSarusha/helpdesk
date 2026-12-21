<?php

declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    fwrite(STDERR, "Error: This tool must be executed from the command line.\n");
    exit(1);
}

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;

echo "========================================================\n";
echo "  SLR ICT Support - Demo Assets & Tickets Seeder        \n";
echo "========================================================\n\n";

$db = Database::getConnection();

try {
    $db->beginTransaction();

    // ---------------------------------------------------------
    // 1. Resolve Required Operating Units
    // ---------------------------------------------------------
    $getOrgId = function (string $name, int $fallback = 1) use ($db): int {
        $stmt = $db->prepare("SELECT org_unit_id FROM org_unit WHERE unit_name = ? LIMIT 1");
        $stmt->execute([$name]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int) $val : $fallback;
    };

    $ictBranchId = $getOrgId('ICT Branch', 1);
    $gmOfficeId = $getOrgId("General Manager's Office", $ictBranchId);
    $commercialId = $getOrgId("Commercial Superintendent's Sub-Department", $ictBranchId);
    $motivePowerId = $getOrgId("Chief Engineer – Motive Power", $ictBranchId);
    $transportId = $getOrgId("Transportation Sub-Department", $ictBranchId);
    $planningId = $getOrgId("Planning Unit", $ictBranchId);

    // ---------------------------------------------------------
    // 2. Resolve Required Personnel
    // ---------------------------------------------------------
    $getUserId = function (string $username, int $fallback) use ($db): int {
        $stmt = $db->prepare("SELECT user_id FROM app_user WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $val = $stmt->fetchColumn();
        return $val !== false ? (int) $val : $fallback;
    };

    $adminId = $getUserId('admin', 2);
    $techId = $getUserId('technician', 3);
    $officerId = $getUserId('officer', 4);

    // Ensure personnel have sample contact numbers for autofill testing
    $db->prepare("UPDATE app_user SET contact_number = '071-8822334' WHERE username = 'officer' AND (contact_number IS NULL OR contact_number = '')")->execute();
    $db->prepare("UPDATE app_user SET contact_number = '077-9988776' WHERE username = 'technician' AND (contact_number IS NULL OR contact_number = '')")->execute();
    $db->prepare("UPDATE app_user SET contact_number = '011-2432222' WHERE username = 'admin' AND (contact_number IS NULL OR contact_number = '')")->execute();

    // ---------------------------------------------------------
    // 3. Resolve Asset Types & Common Problems
    // ---------------------------------------------------------
    $typeMap = [];
    $typeRows = $db->query("SELECT asset_type_id, type_name FROM asset_type")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($typeRows as $tr) {
        $typeMap[$tr['type_name']] = (int) $tr['asset_type_id'];
    }

    $pcTypeId = $typeMap['Desktop Computer'] ?? $typeMap['PC'] ?? 4;
    $printerTypeId = $typeMap['Ticket Printer'] ?? $typeMap['Printer'] ?? 6;
    $switchTypeId = $typeMap['Network Switch / Router'] ?? 7;
    $upsTypeId = $typeMap['UPS / Power Backup'] ?? 8;
    $laptopTypeId = $typeMap['Laptop Computer'] ?? 5;
    $scannerTypeId = $typeMap['Barcode / QR Scanner'] ?? 9;

    $probMap = [];
    $probRows = $db->query("SELECT common_problem_id, problem_name FROM common_problem")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($probRows as $pr) {
        $probMap[$pr['problem_name']] = (int) $pr['common_problem_id'];
    }

    $hwProbId = $probMap['Hardware failure'] ?? 1;
    $swProbId = $probMap['Software or application issue'] ?? 2;
    $netProbId = $probMap['Network or connectivity issue'] ?? 3;
    $prnProbId = $probMap['Printer or peripheral issue'] ?? 4;
    $upsProbId = $probMap['Power or UPS issue'] ?? 6;

    // ---------------------------------------------------------
    // 4. Seed Demo Hardware Assets (Additive & Idempotent)
    // ---------------------------------------------------------
    $demoAssets = [
        [
            'serial' => 'SLR-PC-2025-001',
            'type_id' => $pcTypeId,
            'home' => $gmOfficeId,
            'loc' => $gmOfficeId,
            'reg_by' => $officerId,
            'mfr' => 'Dell Technologies',
            'model' => 'OptiPlex 7000 SFF',
            'desc' => 'General Manager\'s Office - Executive Secretary Workstation',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'serial' => 'SLR-PRN-2025-002',
            'type_id' => $printerTypeId,
            'home' => $commercialId,
            'loc' => $commercialId,
            'reg_by' => $officerId,
            'mfr' => 'Custom S.p.A.',
            'model' => 'TK302 Heavy Duty Ticket Printer',
            'desc' => 'Colombo Fort Main Booking Office - Counter 03 Ticket Machine',
            'lifecycle' => 'in_service',
            'condition' => 'faulty',
        ],
        [
            'serial' => 'SLR-NET-2024-003',
            'type_id' => $switchTypeId,
            'home' => $ictBranchId,
            'loc' => $ictBranchId,
            'reg_by' => $adminId,
            'mfr' => 'Cisco Systems',
            'model' => 'Catalyst 2960-X 48-Port PoE',
            'desc' => 'ICT Server Room - Main Distribution Rack B2',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'serial' => 'SLR-UPS-2024-004',
            'type_id' => $upsTypeId,
            'home' => $motivePowerId,
            'loc' => $motivePowerId,
            'reg_by' => $officerId,
            'mfr' => 'APC Schneider Electric',
            'model' => 'Smart-UPS RT 3000VA On-Line',
            'desc' => 'Motive Power Telemetry & Engine Diagnostics Backup Power',
            'lifecycle' => 'under_repair',
            'condition' => 'faulty',
        ],
        [
            'serial' => 'SLR-LPT-2025-005',
            'type_id' => $laptopTypeId,
            'home' => $planningId,
            'loc' => $planningId,
            'reg_by' => $officerId,
            'mfr' => 'Lenovo',
            'model' => 'ThinkPad T14 Gen 4',
            'desc' => 'Planning Unit - Senior Civil Engineer Field Inspection Workstation',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'serial' => 'SLR-SCN-2025-006',
            'type_id' => $scannerTypeId,
            'home' => $transportId,
            'loc' => $transportId,
            'reg_by' => $officerId,
            'mfr' => 'Zebra Technologies',
            'model' => 'DS2208 Handheld 2D Imager',
            'desc' => 'Passenger Gate 02 E-Ticket Turnstile Validation Scanner',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
    ];

    $stmtFindAsset = $db->prepare("SELECT asset_id FROM asset WHERE serial_number = ? LIMIT 1");
    $stmtInsertAsset = $db->prepare("
        INSERT INTO asset (
            asset_type_id, home_org_unit_id, current_location_org_unit_id,
            registered_by, serial_number, manufacturer, model,
            description, lifecycle_status, current_condition, registered_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtUpdateAsset = $db->prepare("
        UPDATE asset
        SET asset_type_id = ?, home_org_unit_id = ?, current_location_org_unit_id = ?,
            manufacturer = ?, model = ?, description = ?, lifecycle_status = ?,
            current_condition = ?, updated_at = NOW()
        WHERE asset_id = ?
    ");

    $assetIdMap = [];
    foreach ($demoAssets as $idx => $a) {
        $stmtFindAsset->execute([$a['serial']]);
        $existingId = $stmtFindAsset->fetchColumn();
        $regTime = date('Y-m-d H:i:s', strtotime('-' . (30 - ($idx * 4)) . ' days'));

        if ($existingId !== false) {
            $assetId = (int) $existingId;
            $stmtUpdateAsset->execute([
                $a['type_id'], $a['home'], $a['loc'],
                $a['mfr'], $a['model'], $a['desc'],
                $a['lifecycle'], $a['condition'],
                $assetId
            ]);
        } else {
            $stmtInsertAsset->execute([
                $a['type_id'], $a['home'], $a['loc'],
                $a['reg_by'], $a['serial'], $a['mfr'],
                $a['model'], $a['desc'], $a['lifecycle'],
                $a['condition'], $regTime
            ]);
            $assetId = (int) $db->lastInsertId();
        }
        $assetIdMap[$a['serial']] = $assetId;
    }

    echo "  [OK] Demo hardware assets ready (" . count($assetIdMap) . " assets)\n";

    // ---------------------------------------------------------
    // 5. Seed Condition History for Demo Assets
    // ---------------------------------------------------------
    $stmtCondCheck = $db->prepare("SELECT COUNT(*) FROM asset_condition_history WHERE asset_id = ? AND verification_method = ?");
    $stmtCondInsert = $db->prepare("
        INSERT INTO asset_condition_history (asset_id, verified_by, condition_value, verification_method, observations, verified_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $condEntries = [
        [$assetIdMap['SLR-PC-2025-001'], $officerId, 'working', 'Initial Commissioning', 'Acceptance test completed. Standard SLR enterprise OS image deployed.', date('Y-m-d H:i:s', strtotime('-30 days'))],
        [$assetIdMap['SLR-PRN-2025-002'], $techId, 'faulty', 'Operational Diagnostic', 'Thermal printer cutter assembly jammed; gears locked.', date('Y-m-d H:i:s', strtotime('-4 hours'))],
        [$assetIdMap['SLR-UPS-2024-004'], $techId, 'faulty', 'Battery Impedance Test', 'Internal battery cartridge failed impedance check; inverter alarm active.', date('Y-m-d H:i:s', strtotime('-1 day'))],
        [$assetIdMap['SLR-UPS-2024-004'], $techId, 'working', 'Post-Repair Load Test', 'Replacement battery cartridge pack installed. 30-min load test passed.', date('Y-m-d H:i:s', strtotime('-2 hours'))],
    ];

    foreach ($condEntries as $ce) {
        $stmtCondCheck->execute([$ce[0], $ce[3]]);
        if ((int) $stmtCondCheck->fetchColumn() === 0) {
            $stmtCondInsert->execute($ce);
        }
    }

    echo "  [OK] Asset condition history records seeded\n";

    // ---------------------------------------------------------
    // 6. Seed Demo Support Tickets (Comprehensive Lifecycle)
    // ---------------------------------------------------------
    $demoTickets = [
        // Ticket 1: SUBMITTED - New triage item for Admin
        [
            'number' => 'SLR-20261111-DEMO0001',
            'asset_serial' => 'SLR-NET-2024-003',
            'problem_id' => $netProbId,
            'worker_name' => 'Kamal Gunaratne',
            'worker_emp' => 'SLR-EMP-1042',
            'contact_number' => '071-4829102',
            'details' => 'Intermittent port flapping and packet loss on VLAN 20 connecting train scheduling terminals.',
            'severity' => 'high',
            'status' => 'submitted',
            'acceptance_status' => 'pending',
            'created_at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
            'resolved_at' => null,
            'closed_at' => null,
            'resolution' => null,
            'assignment' => null,
            'events' => [
                ['actor' => $officerId, 'type' => 'ticket_submitted', 'from' => null, 'to' => 'submitted', 'details' => 'Ticket lodged by AO on behalf of Train Scheduling operator.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-2 hours'))],
            ],
            'notification' => null,
        ],
        // Ticket 2: ASSIGNED - In technician's queue awaiting work start
        [
            'number' => 'SLR-20261111-DEMO0002',
            'asset_serial' => 'SLR-PRN-2025-002',
            'problem_id' => $prnProbId,
            'worker_name' => 'Sunil Jayasundara',
            'worker_emp' => 'SLR-EMP-3318',
            'contact_number' => '077-3104921',
            'details' => 'Thermal ticket printer cutter blade jammed; printing stops midway through ticket issuance.',
            'severity' => 'high',
            'status' => 'assigned',
            'acceptance_status' => 'pending',
            'created_at' => date('Y-m-d H:i:s', strtotime('-4 hours')),
            'resolved_at' => null,
            'closed_at' => null,
            'resolution' => null,
            'assignment' => [
                'tech_id' => $techId,
                'by' => $adminId,
                'status' => 'assigned',
                'assigned_at' => date('Y-m-d H:i:s', strtotime('-3 hours')),
                'started_at' => null,
                'ended_at' => null,
            ],
            'events' => [
                ['actor' => $officerId, 'type' => 'ticket_submitted', 'from' => null, 'to' => 'submitted', 'details' => 'Ticket lodged by Booking Office AO.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-4 hours'))],
                ['actor' => $adminId, 'type' => 'technician_assigned', 'from' => 'submitted', 'to' => 'assigned', 'details' => 'Assigned to Lead ICT Technician.', 'reason' => 'Dispatched for hardware cutter inspection.', 'at' => date('Y-m-d H:i:s', strtotime('-3 hours'))],
            ],
            'notification' => [
                'user_id' => $techId,
                'type' => 'ticket_assigned',
                'message' => 'Support Ticket SLR-20261111-DEMO0002 has been assigned to you.',
                'at' => date('Y-m-d H:i:s', strtotime('-3 hours')),
            ],
        ],
        // Ticket 3: IN PROGRESS - Technician actively working on site
        [
            'number' => 'SLR-20261111-DEMO0003',
            'asset_serial' => 'SLR-PC-2025-001',
            'problem_id' => $hwProbId,
            'worker_name' => 'Anura Bandara',
            'worker_emp' => 'SLR-EMP-2905',
            'contact_number' => '011-2432222 (Ext. 104)',
            'details' => 'Workstation randomly powers off and displays thermal warning message during peak hours.',
            'severity' => 'medium',
            'status' => 'in_progress',
            'acceptance_status' => 'pending',
            'created_at' => date('Y-m-d H:i:s', strtotime('-6 hours')),
            'resolved_at' => null,
            'closed_at' => null,
            'resolution' => null,
            'assignment' => [
                'tech_id' => $techId,
                'by' => $adminId,
                'status' => 'working',
                'assigned_at' => date('Y-m-d H:i:s', strtotime('-5 hours')),
                'started_at' => date('Y-m-d H:i:s', strtotime('-3 hours')),
                'ended_at' => null,
            ],
            'events' => [
                ['actor' => $officerId, 'type' => 'ticket_submitted', 'from' => null, 'to' => 'submitted', 'details' => 'Ticket submitted by AO for General Manager\'s Office workstation.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-6 hours'))],
                ['actor' => $adminId, 'type' => 'technician_assigned', 'from' => 'submitted', 'to' => 'assigned', 'details' => 'Assigned to technician.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-5 hours'))],
                ['actor' => $techId, 'type' => 'work_started', 'from' => 'assigned', 'to' => 'in_progress', 'details' => 'Technician arrived on site, opened chassis, and initiated thermal paste inspection.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-3 hours'))],
            ],
            'notification' => null,
        ],
        // Ticket 4: RESOLVED - Awaiting AO/BO acceptance or rejection
        [
            'number' => 'SLR-20261111-DEMO0004',
            'asset_serial' => 'SLR-UPS-2024-004',
            'problem_id' => $upsProbId,
            'worker_name' => 'Nimali Rathnayake',
            'worker_emp' => 'SLR-EMP-4512',
            'contact_number' => '071-9921045',
            'details' => 'UPS battery alarm sounding continuously; backup duration dropped to zero during power fluctuations.',
            'severity' => 'high',
            'status' => 'resolved',
            'acceptance_status' => 'pending',
            'created_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
            'resolved_at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
            'closed_at' => null,
            'resolution' => 'Replaced exhausted 12V 9Ah sealed lead-acid battery cartridge pack. Performed 30-minute self-test and calibrated inverter float charge. Passed load test.',
            'assignment' => [
                'tech_id' => $techId,
                'by' => $adminId,
                'status' => 'completed',
                'assigned_at' => date('Y-m-d H:i:s', strtotime('-22 hours')),
                'started_at' => date('Y-m-d H:i:s', strtotime('-18 hours')),
                'ended_at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
            ],
            'events' => [
                ['actor' => $officerId, 'type' => 'ticket_submitted', 'from' => null, 'to' => 'submitted', 'details' => 'Ticket lodged by AO for Motive Power telemetry backup power.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-1 day'))],
                ['actor' => $adminId, 'type' => 'technician_assigned', 'from' => 'submitted', 'to' => 'assigned', 'details' => 'Assigned to Power & Infrastructure technician.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-22 hours'))],
                ['actor' => $techId, 'type' => 'work_started', 'from' => 'assigned', 'to' => 'in_progress', 'details' => 'Commenced battery replacement and DC bus calibration.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-18 hours'))],
                ['actor' => $techId, 'type' => 'ticket_resolved', 'from' => 'in_progress', 'to' => 'resolved', 'details' => 'Repair complete. Ready for AO review.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-2 hours'))],
            ],
            'notification' => [
                'user_id' => $officerId,
                'type' => 'ticket_resolved',
                'message' => 'Ticket SLR-20261111-DEMO0004 has been resolved and is ready for your review.',
                'at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
            ],
        ],
        // Ticket 5: CLOSED - Successfully resolved and accepted by AO/BO
        [
            'number' => 'SLR-20261111-DEMO0005',
            'asset_serial' => 'SLR-LPT-2025-005',
            'problem_id' => $swProbId,
            'worker_name' => 'Dhammika Silva',
            'worker_emp' => 'SLR-EMP-5120',
            'contact_number' => '076-5541290',
            'details' => 'GIS Railway track layout viewer failing to launch after OS security patch update.',
            'severity' => 'medium',
            'status' => 'closed',
            'acceptance_status' => 'accepted',
            'created_at' => date('Y-m-d H:i:s', strtotime('-3 days')),
            'resolved_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
            'closed_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
            'resolution' => 'Updated graphics driver to certified release and cleared cached GIS projection databases. Application successfully launches and renders railway spatial layers.',
            'assignment' => [
                'tech_id' => $techId,
                'by' => $adminId,
                'status' => 'completed',
                'assigned_at' => date('Y-m-d H:i:s', strtotime('-3 days')),
                'started_at' => date('Y-m-d H:i:s', strtotime('-2 days - 4 hours')),
                'ended_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
            ],
            'events' => [
                ['actor' => $officerId, 'type' => 'ticket_submitted', 'from' => null, 'to' => 'submitted', 'details' => 'Ticket lodged by AO for Planning Unit field laptop.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-3 days'))],
                ['actor' => $adminId, 'type' => 'technician_assigned', 'from' => 'submitted', 'to' => 'assigned', 'details' => 'Assigned to Lead ICT Technician.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-3 days'))],
                ['actor' => $techId, 'type' => 'work_started', 'from' => 'assigned', 'to' => 'in_progress', 'details' => 'Applied software patches and verified library dependencies.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-2 days - 4 hours'))],
                ['actor' => $techId, 'type' => 'ticket_resolved', 'from' => 'in_progress', 'to' => 'resolved', 'details' => 'Software patch applied and tested with sample GIS datasets.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-2 days'))],
                ['actor' => $officerId, 'type' => 'ticket_closed', 'from' => 'resolved', 'to' => 'closed', 'details' => 'Resolution verified and accepted by Station AO.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-1 day'))],
            ],
            'notification' => [
                'user_id' => $officerId,
                'type' => 'ticket_closed',
                'message' => 'The resolution for ticket SLR-20261111-DEMO0005 was accepted and the ticket was closed.',
                'at' => date('Y-m-d H:i:s', strtotime('-1 day')),
            ],
        ],
        // Ticket 6: REJECTED - Administrative policy rejection with recorded reason
        [
            'number' => 'SLR-20261111-DEMO0006',
            'asset_serial' => 'SLR-SCN-2025-006',
            'problem_id' => $hwProbId,
            'worker_name' => 'Priyantha Wickramasinghe',
            'worker_emp' => 'SLR-EMP-6733',
            'contact_number' => '011-2691122',
            'details' => 'Requesting replacement scanner because barcode beep sound is deemed too loud for night shift.',
            'severity' => 'low',
            'status' => 'rejected',
            'acceptance_status' => 'rejected',
            'created_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
            'resolved_at' => null,
            'closed_at' => null,
            'resolution' => null,
            'assignment' => null,
            'events' => [
                ['actor' => $officerId, 'type' => 'ticket_submitted', 'from' => null, 'to' => 'submitted', 'details' => 'Ticket lodged by Transportation AO.', 'reason' => null, 'at' => date('Y-m-d H:i:s', strtotime('-2 days'))],
                ['actor' => $adminId, 'type' => 'ticket_rejected', 'from' => 'submitted', 'to' => 'rejected', 'details' => 'Non-authorized hardware replacement request.', 'reason' => 'Beeper volume is configurable via standard programming barcode sheet (Doc SLR-SOP-SCN-02). Replacement hardware not warranted.', 'at' => date('Y-m-d H:i:s', strtotime('-2 days + 2 hours'))],
            ],
            'notification' => [
                'user_id' => $officerId,
                'type' => 'ticket_rejected',
                'message' => 'Ticket SLR-20261111-DEMO0006 was rejected by administration. Reason: Beeper volume is configurable via standard barcode sheet.',
                'at' => date('Y-m-d H:i:s', strtotime('-2 days + 2 hours')),
            ],
        ],
    ];

    $stmtFindTicket = $db->prepare("SELECT ticket_id FROM ticket WHERE ticket_number = ? LIMIT 1");
    $stmtInsertTicket = $db->prepare("
        INSERT INTO ticket (
            asset_id, submitted_by, common_problem_id, ticket_number,
            affected_worker_name, affected_worker_employee_no, contact_number, manual_problem_description,
            problem_details, severity, status, resolution_summary, acceptance_status,
            department_review_status, created_at, resolved_at, closed_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?, 'not_required', ?, ?, ?)
    ");
    $stmtUpdateTicket = $db->prepare("
        UPDATE ticket
        SET asset_id = ?, submitted_by = ?, common_problem_id = ?,
            affected_worker_name = ?, affected_worker_employee_no = ?, contact_number = ?,
            problem_details = ?, severity = ?, status = ?,
            resolution_summary = ?, acceptance_status = ?,
            resolved_at = ?, closed_at = ?, updated_at = NOW()
        WHERE ticket_id = ?
    ");

    $stmtInsertAssign = $db->prepare("
        INSERT INTO ticket_assignment (
            ticket_id, technician_id, assigned_by, assigned_at,
            work_started_at, work_ended_at, assignment_status
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmtInsertEvent = $db->prepare("
        INSERT INTO ticket_event (
            ticket_id, actor_user_id, event_type, from_status,
            to_status, event_details, reason, occurred_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmtInsertNotif = $db->prepare("
        INSERT INTO notification (user_id, ticket_id, notification_type, message, created_at)
        VALUES (?, ?, ?, ?, ?)
    ");

    $seededCount = 0;
    foreach ($demoTickets as $t) {
        $assetId = $assetIdMap[$t['asset_serial']];
        $stmtFindTicket->execute([$t['number']]);
        $existingTicketId = $stmtFindTicket->fetchColumn();

        if ($existingTicketId !== false) {
            $ticketId = (int) $existingTicketId;
            $stmtUpdateTicket->execute([
                $assetId, $officerId, $t['problem_id'],
                $t['worker_name'], $t['worker_emp'], $t['contact_number'],
                $t['details'], $t['severity'], $t['status'],
                $t['resolution'], $t['acceptance_status'],
                $t['resolved_at'], $t['closed_at'],
                $ticketId
            ]);

            // Clear old sub-records for this specific ticket before re-inserting
            $db->prepare("DELETE FROM ticket_assignment WHERE ticket_id = ?")->execute([$ticketId]);
            $db->prepare("DELETE FROM ticket_event WHERE ticket_id = ?")->execute([$ticketId]);
            $db->prepare("DELETE FROM notification WHERE ticket_id = ?")->execute([$ticketId]);
        } else {
            $stmtInsertTicket->execute([
                $assetId, $officerId, $t['problem_id'], $t['number'],
                $t['worker_name'], $t['worker_emp'], $t['contact_number'],
                $t['details'], $t['severity'], $t['status'],
                $t['resolution'], $t['acceptance_status'],
                $t['created_at'], $t['resolved_at'], $t['closed_at']
            ]);
            $ticketId = (int) $db->lastInsertId();
        }

        // Insert assignment if present
        if ($t['assignment'] !== null) {
            $as = $t['assignment'];
            $stmtInsertAssign->execute([
                $ticketId, $as['tech_id'], $as['by'], $as['assigned_at'],
                $as['started_at'], $as['ended_at'], $as['status']
            ]);
        }

        // Insert ticket events
        foreach ($t['events'] as $ev) {
            $stmtInsertEvent->execute([
                $ticketId, $ev['actor'], $ev['type'], $ev['from'],
                $ev['to'], $ev['details'], $ev['reason'], $ev['at']
            ]);
        }

        // Insert notification if present
        if ($t['notification'] !== null) {
            $nf = $t['notification'];
            $stmtInsertNotif->execute([
                $nf['user_id'], $ticketId, $nf['type'], $nf['message'], $nf['at']
            ]);
        }

        $seededCount++;
    }

    $db->commit();

    echo "  [OK] Demo support tickets ready ({$seededCount} tickets across all workflow statuses)\n";
    echo "\n--------------------------------------------------------\n";
    echo "Demo operational dataset successfully installed!\n";
    echo "Summary of Seeded Data:\n";
    echo "  * Assets: 6 hardware units (PC, Printer, Switch, UPS, Laptop, Scanner)\n";
    echo "  * Tickets: 6 operational tickets:\n";
    echo "      - SLR-20261111-DEMO0001 (Submitted - high severity network switch issue)\n";
    echo "      - SLR-20261111-DEMO0002 (Assigned - ticket printer cutter jam, in tech queue)\n";
    echo "      - SLR-20261111-DEMO0003 (In Progress - desktop thermal failure, work started)\n";
    echo "      - SLR-20261111-DEMO0004 (Resolved - UPS battery replacement, awaiting AO review)\n";
    echo "      - SLR-20261111-DEMO0005 (Closed - laptop GIS patch completed and accepted)\n";
    echo "      - SLR-20261111-DEMO0006 (Rejected - unauthorized scanner volume replacement)\n";
    echo "========================================================\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, "[ERROR] Seeding failed: " . $e->getMessage() . "\n");
    exit(1);
}

