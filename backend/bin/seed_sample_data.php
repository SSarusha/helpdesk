<?php

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use App\Core\Database;

echo "========================================================\n";
echo "  SLR ICT Support - Sample Operational Data Seeder      \n";
echo "========================================================\n\n";

$db = Database::getConnection();

try {
    $db->beginTransaction();

    // Reset operational tables before re-seeding for clean idempotence
    $db->exec("SET FOREIGN_KEY_CHECKS = 0");
    $db->exec("DELETE FROM notification");
    $db->exec("DELETE FROM reassignment_request");
    $db->exec("DELETE FROM ticket_assignment");
    $db->exec("DELETE FROM ticket_event");
    $db->exec("DELETE FROM repair_dependency");
    $db->exec("DELETE FROM equipment_handover");
    $db->exec("DELETE FROM ticket");
    $db->exec("DELETE FROM service_job");
    $db->exec("DELETE FROM visit_attendee");
    $db->exec("DELETE FROM maintenance_visit");
    $db->exec("DELETE FROM asset_condition_history");
    $db->exec("SET FOREIGN_KEY_CHECKS = 1");

    // ---------------------------------------------------------
    // 1. Ensure Key Operating Facilities (Org Units) Exist
    // ---------------------------------------------------------
    $facilityDefs = [
        ['name' => 'Colombo Fort Operating Facility', 'type' => 'depot'],
        ['name' => 'Maradana Operating Facility', 'type' => 'depot'],
        ['name' => 'Kandy Operating Facility', 'type' => 'depot'],
        ['name' => 'Galle Operating Facility', 'type' => 'depot'],
        ['name' => 'Ratmalana Locomotive Workshop', 'type' => 'workshop'],
    ];

    $unitMap = ['ICT Division - Headquarters' => 1];
    $stmtCheckUnit = $db->prepare("SELECT org_unit_id FROM org_unit WHERE unit_name = ?");
    $stmtInsertUnit = $db->prepare("INSERT INTO org_unit (unit_name, unit_type) VALUES (?, ?)");

    foreach ($facilityDefs as $f) {
        $stmtCheckUnit->execute([$f['name']]);
        $existingId = $stmtCheckUnit->fetchColumn();
        if ($existingId) {
            $unitMap[$f['name']] = (int) $existingId;
        } else {
            $stmtInsertUnit->execute([$f['name'], $f['type']]);
            $unitMap[$f['name']] = (int) $db->lastInsertId();
        }
    }

    $hqId = 1;
    $fortId = $unitMap['Colombo Fort Operating Facility'];
    $maradanaId = $unitMap['Maradana Operating Facility'];
    $kandyId = $unitMap['Kandy Operating Facility'];
    $galleId = $unitMap['Galle Operating Facility'];
    $ratmalanaId = $unitMap['Ratmalana Locomotive Workshop'];

    echo "  [OK] Operating facilities ready (HQ, Fort, Maradana, Kandy, Galle, Ratmalana)\n";

    // ---------------------------------------------------------
    // 2. Ensure Roles & Operational Personnel Exist
    // ---------------------------------------------------------
    $techRoleId = (int) $db->query("SELECT role_id FROM app_role WHERE role_name = 'TECHNICIAN'")->fetchColumn();
    $officerRoleId = (int) $db->query("SELECT role_id FROM app_role WHERE role_name = 'SYSTEM_USER'")->fetchColumn();
    $pwdHash = '$2y$10$CAEZksk8obmDZtboc3a.gOHsRzIvL07zrkxkXNnjPEJHLyrbUBL7G'; // Password@123

    $leadTechId = 3; // Seed account 'technician'
    $adminId = 2;    // Seed account 'admin'
    $officerId = 4;  // Seed account 'officer'

    $stmtCheckUser = $db->prepare("SELECT user_id FROM app_user WHERE username = ?");
    $stmtInsertUser = $db->prepare("
        INSERT INTO app_user (org_unit_id, role_id, full_name, username, email, password_hash, account_status)
        VALUES (?, ?, ?, ?, ?, ?, 'active')
    ");

    $operationalPersonnel = [
        ['org' => $maradanaId, 'role' => $techRoleId, 'name' => 'Wimal Jayasinghe', 'username' => 'technician2', 'email' => 'wimal.tech@railway.gov.lk'],
        ['org' => $fortId, 'role' => $techRoleId, 'name' => 'Saman Priyashantha', 'username' => 'technician3', 'email' => 'saman.tech@railway.gov.lk'],
        ['org' => $kandyId, 'role' => $techRoleId, 'name' => 'Nuwan Bandara', 'username' => 'technician4', 'email' => 'nuwan.tech@railway.gov.lk'],
        ['org' => $fortId, 'role' => $officerRoleId, 'name' => 'Priyantha Gunawardena', 'username' => 'officer_fort', 'email' => 'priyantha.ao@railway.gov.lk'],
        ['org' => $maradanaId, 'role' => $officerRoleId, 'name' => 'Anura Senanayake', 'username' => 'officer_maradana', 'email' => 'anura.ao@railway.gov.lk'],
        ['org' => $kandyId, 'role' => $officerRoleId, 'name' => 'Mahinda Dissanayake', 'username' => 'officer_kandy', 'email' => 'mahinda.ao@railway.gov.lk'],
        ['org' => $galleId, 'role' => $officerRoleId, 'name' => 'Chandima Alwis', 'username' => 'officer_galle', 'email' => 'chandima.ao@railway.gov.lk'],
    ];

    $userIdMap = [
        'admin' => $adminId,
        'technician' => $leadTechId,
        'officer' => $officerId,
    ];

    foreach ($operationalPersonnel as $p) {
        $stmtCheckUser->execute([$p['username']]);
        $existing = $stmtCheckUser->fetchColumn();
        if ($existing) {
            $userIdMap[$p['username']] = (int) $existing;
        } else {
            $stmtInsertUser->execute([$p['org'], $p['role'], $p['name'], $p['username'], $p['email'], $pwdHash]);
            $userIdMap[$p['username']] = (int) $db->lastInsertId();
        }
    }

    $tech2Id = $userIdMap['technician2'];
    $tech3Id = $userIdMap['technician3'];
    $tech4Id = $userIdMap['technician4'];
    $officerFortId = $userIdMap['officer_fort'];
    $officerMaradanaId = $userIdMap['officer_maradana'];
    $officerKandyId = $userIdMap['officer_kandy'];
    $officerGalleId = $userIdMap['officer_galle'];

    echo "  [OK] Operational personnel ready: 4 Field Technicians, 5 AO/BO Officers\n";

    // ---------------------------------------------------------
    // 3. Ensure Asset Types & Seed Hardware Assets
    // ---------------------------------------------------------
    $typeMap = [];
    $typeRows = $db->query("SELECT asset_type_id, type_name FROM asset_type")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($typeRows as $tr) {
        $typeMap[$tr['type_name']] = (int) $tr['asset_type_id'];
    }

    $pcTypeId = $typeMap['Desktop Computer'] ?? $typeMap['PC'] ?? 1;
    $printerTypeId = $typeMap['Ticket Printer'] ?? $typeMap['Printer'] ?? 3;
    $switchTypeId = $typeMap['Network Switch / Router'] ?? 4;
    $upsTypeId = $typeMap['UPS / Power Backup'] ?? 5;
    $scannerTypeId = $typeMap['Barcode / QR Scanner'] ?? 6;
    $laptopTypeId = $typeMap['Laptop Computer'] ?? 2;

    $assetsToInsert = [
        [
            'type_id' => $pcTypeId,
            'serial' => 'SLR-PC-2024-001',
            'home' => $fortId,
            'loc' => $fortId,
            'reg_by' => $officerFortId,
            'mfr' => 'Dell Technologies',
            'model' => 'OptiPlex 7090 Micro',
            'desc' => 'Colombo Fort Ticketing Office - Counter 01 Terminal',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $printerTypeId,
            'serial' => 'SLR-PRN-2024-002',
            'home' => $maradanaId,
            'loc' => $maradanaId,
            'reg_by' => $officerMaradanaId,
            'mfr' => 'Epson',
            'model' => 'TM-T88VI High-Speed Thermal',
            'desc' => 'Maradana Operating Facility Ticket Counter 03',
            'lifecycle' => 'under_repair',
            'condition' => 'faulty',
        ],
        [
            'type_id' => $switchTypeId,
            'serial' => 'SLR-NET-2023-003',
            'home' => $hqId,
            'loc' => $hqId,
            'reg_by' => $officerId,
            'mfr' => 'Cisco Systems',
            'model' => 'Catalyst 2960-X 48-Port PoE',
            'desc' => 'Railway Headquarters Server Room - Rack A3',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $upsTypeId,
            'serial' => 'SLR-UPS-2024-004',
            'home' => $kandyId,
            'loc' => $kandyId,
            'reg_by' => $officerKandyId,
            'mfr' => 'APC Schneider Electric',
            'model' => 'Smart-UPS RT 3000VA On-Line',
            'desc' => 'Kandy Telecommunication & Signals Node',
            'lifecycle' => 'in_service',
            'condition' => 'faulty',
        ],
        [
            'type_id' => $scannerTypeId,
            'serial' => 'SLR-SCN-2024-005',
            'home' => $fortId,
            'loc' => $fortId,
            'reg_by' => $officerFortId,
            'mfr' => 'Honeywell',
            'model' => 'Xenon 1900G Heavy Duty 2D',
            'desc' => 'Colombo Fort Parcel & Cargo Dispatch Counter',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $laptopTypeId,
            'serial' => 'SLR-LPT-2025-006',
            'home' => $hqId,
            'loc' => $hqId,
            'reg_by' => $officerId,
            'mfr' => 'Lenovo',
            'model' => 'ThinkPad T14 Gen 4',
            'desc' => 'Chief Operations Officer Field Inspection Unit',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $pcTypeId,
            'serial' => 'SLR-PC-2024-007',
            'home' => $galleId,
            'loc' => $galleId,
            'reg_by' => $officerGalleId,
            'mfr' => 'HP Inc.',
            'model' => 'ProDesk 400 G7 SFF',
            'desc' => 'Galle Operating Facility Ticket Office - Counter 02 Terminal',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $printerTypeId,
            'serial' => 'SLR-PRN-2024-008',
            'home' => $fortId,
            'loc' => $fortId,
            'reg_by' => $officerFortId,
            'mfr' => 'Custom S.p.A.',
            'model' => 'TK302 Ticket Issuing Printer',
            'desc' => 'Colombo Fort Main Booking Office - Counter 02',
            'lifecycle' => 'in_service',
            'condition' => 'faulty',
        ],
        [
            'type_id' => $switchTypeId,
            'serial' => 'SLR-NET-2023-009',
            'home' => $ratmalanaId,
            'loc' => $ratmalanaId,
            'reg_by' => $officerId,
            'mfr' => 'Cisco Systems',
            'model' => 'Catalyst 9200L Gigabit Switch',
            'desc' => 'Ratmalana Locomotive Workshop - Signaling Telemetry Gateway',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $upsTypeId,
            'serial' => 'SLR-UPS-2024-010',
            'home' => $maradanaId,
            'loc' => $maradanaId,
            'reg_by' => $officerMaradanaId,
            'mfr' => 'Vertiv Liebert',
            'model' => 'GXT5-5000IRT5UXLE 5kVA',
            'desc' => 'Maradana Central Signaling Dispatch Room',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $scannerTypeId,
            'serial' => 'SLR-SCN-2024-011',
            'home' => $kandyId,
            'loc' => $kandyId,
            'reg_by' => $officerKandyId,
            'mfr' => 'Zebra Technologies',
            'model' => 'DS2208 Handheld Area Imager',
            'desc' => 'Kandy Passenger Baggage & Luggage Counter',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
        [
            'type_id' => $laptopTypeId,
            'serial' => 'SLR-LPT-2025-012',
            'home' => $ratmalanaId,
            'loc' => $ratmalanaId,
            'reg_by' => $officerId,
            'mfr' => 'Panasonic',
            'model' => 'Toughbook 55 Ruggedized',
            'desc' => 'Diesel Locomotive Telemetry & Diagnostics Diagnostic Unit',
            'lifecycle' => 'in_service',
            'condition' => 'working',
        ],
    ];

    $assetIds = [];
    $stmtAsset = $db->prepare("
        INSERT INTO asset (asset_type_id, home_org_unit_id, current_location_org_unit_id, registered_by, serial_number, manufacturer, model, description, lifecycle_status, current_condition)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE model = VALUES(model), current_location_org_unit_id = VALUES(current_location_org_unit_id), current_condition = VALUES(current_condition), lifecycle_status = VALUES(lifecycle_status)
    ");

    foreach ($assetsToInsert as $a) {
        $stmtAsset->execute([
            $a['type_id'],
            $a['home'],
            $a['loc'],
            $a['reg_by'],
            $a['serial'],
            $a['mfr'],
            $a['model'],
            $a['desc'],
            $a['lifecycle'],
            $a['condition'],
        ]);
        $assetId = (int) $db->query("SELECT asset_id FROM asset WHERE serial_number = '{$a['serial']}'")->fetchColumn();
        $assetIds[$a['serial']] = $assetId;
    }

    echo "  [OK] Hardware assets seeded: " . count($assetIds) . " records\n";

    // ---------------------------------------------------------
    // 4. Asset Condition History Entries
    // ---------------------------------------------------------
    $stmtCond = $db->prepare("
        INSERT INTO asset_condition_history (asset_id, verified_by, condition_value, verification_method, observations, verified_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    $conditionEntries = [
        [$assetIds['SLR-PC-2024-001'], $adminId, 'working', 'Commissioning Test', 'Commissioning acceptance test passed. Standard SLR passenger ticketing suite installed.', date('Y-m-d H:i:s', strtotime('-90 days'))],
        [$assetIds['SLR-PRN-2024-002'], $leadTechId, 'faulty', 'Physical Diagnostic', 'Thermal print head burnt out on right alignment; feed gears slipping.', date('Y-m-d H:i:s', strtotime('-1 day'))],
        [$assetIds['SLR-UPS-2024-004'], $tech4Id, 'faulty', 'Battery Load Test', 'Battery cells 4 & 5 degraded below nominal voltage; inverter fault code E-04.', date('Y-m-d H:i:s', strtotime('-2 days'))],
        [$assetIds['SLR-PRN-2024-008'], $tech2Id, 'faulty', 'Optical Verification', 'QR code sensor misaligned; barcode verification failure.', date('Y-m-d H:i:s', strtotime('-3 hours'))],
    ];

    foreach ($conditionEntries as $ce) {
        $stmtCond->execute($ce);
    }

    // ---------------------------------------------------------
    // 5. Common Problems Map
    // ---------------------------------------------------------
    $probRows = $db->query("SELECT common_problem_id, problem_name FROM common_problem")->fetchAll(PDO::FETCH_KEY_PAIR);
    $probNameMap = array_flip($probRows);

    $hwProbId = $probNameMap['Hardware failure'] ?? 1;
    $swProbId = $probNameMap['Software or application issue'] ?? 2;
    $netProbId = $probNameMap['Network or connectivity issue'] ?? 3;
    $prnProbId = $probNameMap['Printer or peripheral issue'] ?? 4;
    $upsProbId = $probNameMap['Power or UPS issue'] ?? 6;

    // ---------------------------------------------------------
    // 6. Seed Support Tickets Across All Operational Stages
    // ---------------------------------------------------------
    $stmtTicket = $db->prepare("
        INSERT INTO ticket (
            asset_id, submitted_by, common_problem_id, ticket_number,
            affected_worker_name, affected_worker_employee_no, manual_problem_description,
            problem_details, severity, status, resolution_summary, acceptance_status, created_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE problem_details = VALUES(problem_details), status = VALUES(status), severity = VALUES(severity)
    ");

    $stmtAssign = $db->prepare("
        INSERT INTO ticket_assignment (ticket_id, technician_id, assigned_by, assigned_at, assignment_status)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmtEvent = $db->prepare("
        INSERT INTO ticket_event (ticket_id, actor_user_id, event_type, from_status, to_status, event_details, reason, occurred_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    // --- TICKET 1: Submitted (Pending Triage - High) ---
    $t1Num = 'SLR-20261028-01';
    $stmtTicket->execute([
        $assetIds['SLR-PC-2024-001'],
        $officerFortId,
        $swProbId,
        $t1Num,
        'Sunil Jayasundara',
        'SLR-EMP-4102',
        null,
        'Electronic ticketing software freezes upon printing suburban commuter tickets during morning peak rush.',
        'high',
        'submitted',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-3 hours')),
    ]);
    $t1Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t1Num}'")->fetchColumn();
    $stmtEvent->execute([$t1Id, $officerFortId, 'ticket_submitted', null, 'submitted', 'Ticket lodged by AO on behalf of Counter 01 operator.', null, date('Y-m-d H:i:s', strtotime('-3 hours'))]);

    // --- TICKET 2: Submitted (Pending Triage - Critical Severity) ---
    $t2Num = 'SLR-20261028-02';
    $stmtTicket->execute([
        $assetIds['SLR-NET-2023-009'],
        $officerMaradanaId,
        $netProbId,
        $t2Num,
        'Rohan Gunasekara',
        'SLR-EMP-1192',
        null,
        'Telemetry network bridge to signaling relays intermittent; packet loss exceeding 45%. Urgent technician dispatch requested.',
        'critical',
        'submitted',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-1 hour')),
    ]);
    $t2Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t2Num}'")->fetchColumn();
    $stmtEvent->execute([$t2Id, $officerMaradanaId, 'ticket_submitted', null, 'submitted', 'Critical network degradation lodged by Train Control Officer.', null, date('Y-m-d H:i:s', strtotime('-1 hour'))]);

    // --- TICKET 3: Submitted (Pending Triage - Medium Severity) ---
    $t3Num = 'SLR-20261028-03';
    $stmtTicket->execute([
        $assetIds['SLR-PRN-2024-008'],
        $officerFortId,
        $prnProbId,
        $t3Num,
        'Kamal Wickramasinghe',
        'SLR-EMP-8831',
        null,
        'Thermal ticket printer printing faint, unreadable barcode validation marks at Counter 02. Passengers unable to scan at automated turnstiles.',
        'medium',
        'submitted',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-2 hours')),
    ]);
    $t3Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t3Num}'")->fetchColumn();
    $stmtEvent->execute([$t3Id, $officerFortId, 'ticket_submitted', null, 'submitted', 'Ticket lodged for ticket printer alignment.', null, date('Y-m-d H:i:s', strtotime('-2 hours'))]);

    // --- TICKET 4: Submitted (Pending Triage - Low Severity) ---
    $t4Num = 'SLR-20261028-04';
    $stmtTicket->execute([
        $assetIds['SLR-SCN-2024-011'],
        $officerKandyId,
        $hwProbId,
        $t4Num,
        'Dhammika Bandara',
        'SLR-EMP-6045',
        null,
        'Luggage intake handheld 2D scanner stand swivel joint loose; scanner repeatedly falls off mounting bracket during operations.',
        'low',
        'submitted',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-5 hours')),
    ]);
    $t4Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t4Num}'")->fetchColumn();
    $stmtEvent->execute([$t4Id, $officerKandyId, 'ticket_submitted', null, 'submitted', 'Peripheral mounting defect submitted.', null, date('Y-m-d H:i:s', strtotime('-5 hours'))]);

    // --- TICKET 5: Assigned to Lead Technician ---
    $t5Num = 'SLR-20261028-05';
    $stmtTicket->execute([
        $assetIds['SLR-PRN-2024-002'],
        $officerMaradanaId,
        $prnProbId,
        $t5Num,
        'Sarath Weerasinghe',
        'SLR-EMP-2381',
        null,
        'Thermal printer feed roller gear mechanism jammed; ticket receipt rolls fail to advance and print output is smudge-distorted.',
        'high',
        'assigned',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-8 hours')),
    ]);
    $t5Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t5Num}'")->fetchColumn();
    $stmtEvent->execute([$t5Id, $officerMaradanaId, 'ticket_submitted', null, 'submitted', 'Ticket lodged by AO.', null, date('Y-m-d H:i:s', strtotime('-8 hours'))]);
    $stmtAssign->execute([$t5Id, $leadTechId, $adminId, date('Y-m-d H:i:s', strtotime('-7 hours')), 'assigned']);
    $stmtEvent->execute([$t5Id, $adminId, 'technician_assigned', 'submitted', 'assigned', 'Assigned to Lead ICT Technician.', 'Dispatched for physical inspection.', date('Y-m-d H:i:s', strtotime('-7 hours'))]);

    // --- TICKET 6: In Progress with a PENDING Reassignment Request ---
    $t6Num = 'SLR-20261028-06';
    $stmtTicket->execute([
        $assetIds['SLR-NET-2023-003'],
        $officerId,
        $netProbId,
        $t6Num,
        'Bandara Dissanayake',
        'SLR-EMP-5520',
        null,
        'Core network switch uplink ports 12 to 16 experiencing packet drop. SFP fiber transceiver module signal degraded.',
        'critical',
        'in_progress',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-12 hours')),
    ]);
    $t6Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t6Num}'")->fetchColumn();
    $stmtAssign->execute([$t6Id, $leadTechId, $adminId, date('Y-m-d H:i:s', strtotime('-11 hours')), 'working']);
    $t6AssignId = (int) $db->lastInsertId();
    $stmtEvent->execute([$t6Id, $leadTechId, 'work_started', 'assigned', 'in_progress', 'Technician arrived on site and commenced diagnostic inspection.', null, date('Y-m-d H:i:s', strtotime('-10 hours'))]);

    // Insert Pending Reassignment Request
    $db->prepare("
        INSERT INTO reassignment_request (assignment_id, requested_by, proposed_technician_id, reason, request_status, requested_at)
        VALUES (?, ?, ?, ?, 'pending', ?)
    ")->execute([
        $t6AssignId,
        $leadTechId,
        $tech3Id,
        'Single-mode optical fiber splicing tool and 10G SFP module required. Requesting handover to Network Specialist.',
        date('Y-m-d H:i:s', strtotime('-2 hours')),
    ]);

    // --- TICKET 7: Assigned with an APPROVED Reassignment Request ---
    $t7Num = 'SLR-20261028-07';
    $stmtTicket->execute([
        $assetIds['SLR-UPS-2024-004'],
        $officerKandyId,
        $upsProbId,
        $t7Num,
        'Chandana Perera',
        'SLR-EMP-7712',
        null,
        'UPS battery backup pack failed load test. Continuous fault tone sounding in telecommunications equipment room.',
        'high',
        'assigned',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-1 day')),
    ]);
    $t7Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t7Num}'")->fetchColumn();
    $stmtAssign->execute([$t7Id, $leadTechId, $adminId, date('Y-m-d H:i:s', strtotime('-22 hours')), 'reassigned']);
    $t7OldAssignId = (int) $db->lastInsertId();

    $db->prepare("
        INSERT INTO reassignment_request (assignment_id, requested_by, proposed_technician_id, reviewed_by, reason, request_status, requested_at, reviewed_at)
        VALUES (?, ?, ?, ?, ?, 'approved', ?, ?)
    ")->execute([
        $t7OldAssignId,
        $leadTechId,
        $tech4Id,
        $adminId,
        'Heavy battery bank replacement requires hardware team specialist with trolley hoist.',
        date('Y-m-d H:i:s', strtotime('-18 hours')),
        date('Y-m-d H:i:s', strtotime('-16 hours')),
    ]);
    $stmtAssign->execute([$t7Id, $tech4Id, $adminId, date('Y-m-d H:i:s', strtotime('-16 hours')), 'assigned']);
    $stmtEvent->execute([$t7Id, $adminId, 'reassignment_approved', 'assigned', 'assigned', 'Reassigned to Power & Infrastructure Specialist.', 'Dispatched replacement technician.', date('Y-m-d H:i:s', strtotime('-16 hours'))]);

    // --- TICKET 8: In Progress with a REJECTED Reassignment Request ---
    $t8Num = 'SLR-20261028-08';
    $stmtTicket->execute([
        $assetIds['SLR-LPT-2025-006'],
        $officerId,
        $swProbId,
        $t8Num,
        'Sunil Shantha',
        'SLR-EMP-1044',
        null,
        'Railway Track Inspection CAD software crashes upon launching GIS telemetry layer.',
        'medium',
        'in_progress',
        null,
        'pending',
        date('Y-m-d H:i:s', strtotime('-30 hours')),
    ]);
    $t8Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t8Num}'")->fetchColumn();
    $stmtAssign->execute([$t8Id, $tech3Id, $adminId, date('Y-m-d H:i:s', strtotime('-24 hours')), 'working']);
    $t8AssignId = (int) $db->lastInsertId();

    $db->prepare("
        INSERT INTO reassignment_request (assignment_id, requested_by, proposed_technician_id, reviewed_by, reason, request_status, requested_at, reviewed_at)
        VALUES (?, ?, ?, ?, ?, 'rejected', ?, ?)
    ")->execute([
        $t8AssignId,
        $tech3Id,
        $leadTechId,
        $adminId,
        'Specialist CAD vendor diagnostic hotline required; requesting lead technician escalation.',
        date('Y-m-d H:i:s', strtotime('-20 hours')),
        date('Y-m-d H:i:s', strtotime('-19 hours')),
    ]);
    $stmtEvent->execute([$t8Id, $adminId, 'reassignment_rejected', 'in_progress', 'in_progress', 'Reassignment request rejected by administration.', 'Standard workstation GIS cache clearing and driver re-installation procedure applies. Retain ticket and apply SOP KB-044.', date('Y-m-d H:i:s', strtotime('-19 hours'))]);

    // --- TICKET 9: Resolved (Awaiting AO/BO Acceptance) ---
    $t9Num = 'SLR-20261028-09';
    $stmtTicket->execute([
        $assetIds['SLR-SCN-2024-005'],
        $officerFortId,
        $hwProbId,
        $t9Num,
        'Nimali Rathnayake',
        'SLR-EMP-3390',
        null,
        'Barcode scanner cable connector loose; reader cuts out while scanning inward consignment waybills.',
        'low',
        'resolved',
        'Replaced damaged USB connection cable and performed optical alignment. Tested on standard SLR passenger and parcel barcodes with 100% read rate.',
        'pending',
        date('Y-m-d H:i:s', strtotime('-2 days')),
    ]);
    $t9Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t9Num}'")->fetchColumn();
    $stmtAssign->execute([$t9Id, $tech2Id, $adminId, date('Y-m-d H:i:s', strtotime('-40 hours')), 'completed']);
    $db->prepare("UPDATE ticket SET resolved_at = ? WHERE ticket_id = ?")->execute([date('Y-m-d H:i:s', strtotime('-5 hours')), $t9Id]);
    $stmtEvent->execute([$t9Id, $tech2Id, 'ticket_resolved', 'in_progress', 'resolved', 'Repair complete. Awaiting AO/BO resolution review.', null, date('Y-m-d H:i:s', strtotime('-5 hours'))]);

    // --- TICKET 10: Closed (Accepted by AO/BO) ---
    $t10Num = 'SLR-20261027-10';
    $stmtTicket->execute([
        $assetIds['SLR-PC-2024-007'],
        $officerGalleId,
        $hwProbId,
        $t10Num,
        'Lalith Kumara',
        'SLR-EMP-9021',
        null,
        'Workstation power supply fan emitting loud bearing noise and chassis overheating.',
        'medium',
        'closed',
        'Installed replacement 350W ATX power supply and cleaned internal chassis heat sink. 24-hour burn-in diagnostic test completed without errors.',
        'accepted',
        date('Y-m-d H:i:s', strtotime('-4 days')),
    ]);
    $t10Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t10Num}'")->fetchColumn();
    $stmtAssign->execute([$t10Id, $tech2Id, $adminId, date('Y-m-d H:i:s', strtotime('-3 days')), 'completed']);
    $db->prepare("UPDATE ticket SET resolved_at = ?, closed_at = ? WHERE ticket_id = ?")->execute([
        date('Y-m-d H:i:s', strtotime('-2 days')),
        date('Y-m-d H:i:s', strtotime('-1 day')),
        $t10Id,
    ]);
    $stmtEvent->execute([$t10Id, $officerGalleId, 'ticket_closed', 'resolved', 'closed', 'Resolution verified and accepted by Station AO.', null, date('Y-m-d H:i:s', strtotime('-1 day'))]);

    // --- TICKET 11: Rejected by Administration ---
    $t11Num = 'SLR-20261027-11';
    $stmtTicket->execute([
        $assetIds['SLR-PC-2024-001'],
        $officerFortId,
        $hwProbId,
        $t11Num,
        'Chandrapala Silva',
        'SLR-EMP-8840',
        null,
        'Requesting installation of private commercial television streaming software on ticketing workstation.',
        'low',
        'rejected',
        null,
        'rejected',
        date('Y-m-d H:i:s', strtotime('-3 days')),
    ]);
    $t11Id = (int) $db->query("SELECT ticket_id FROM ticket WHERE ticket_number = '{$t11Num}'")->fetchColumn();
    $stmtEvent->execute([$t11Id, $adminId, 'ticket_rejected', 'submitted', 'rejected', 'Non-authorized non-operational software request.', 'Violation of SLR ICT Acceptable Use Policy clause 4.2. Workstations are dedicated to train dispatch and ticketing only.', date('Y-m-d H:i:s', strtotime('-3 days'))]);

    echo "  [OK] Tickets seeded: 11 operational tickets (4 Submitted/Pending Triage, 2 Assigned, 2 In Progress, 1 Resolved, 1 Closed, 1 Rejected)\n";

    // ---------------------------------------------------------
    // 7. Seed Maintenance Visits
    // ---------------------------------------------------------
    $stmtVisit = $db->prepare("
        INSERT INTO maintenance_visit (location_org_unit_id, scheduled_by, visit_date, actual_start_at, status, notes)
        VALUES (?, ?, ?, ?, ?, ?)
    ");

    // Visit 1: Scheduled Upcoming Visit (Kandy)
    $stmtVisit->execute([
        $kandyId,
        $adminId,
        date('Y-m-d', strtotime('+5 days')),
        null,
        'scheduled',
        'Q4 Scheduled preventive servicing for Kandy telecommunication nodes, switch racks, and UPS battery backup systems.',
    ]);
    $v1Id = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO visit_attendee (visit_id, user_id) VALUES (?, ?), (?, ?)")->execute([
        $v1Id, $leadTechId,
        $v1Id, $tech4Id,
    ]);
    $db->prepare("
        INSERT INTO service_job (visit_id, asset_id, section_org_unit_id, job_number, comments)
        VALUES (?, ?, ?, 'JOB-202611-001', 'Switch fan cleaning, optical dust cover replacement, UPS load testing.')
    ")->execute([$v1Id, $assetIds['SLR-UPS-2024-004'], $kandyId]);

    // Visit 2: In-Progress Visit (Colombo Fort Booking Office)
    $stmtVisit->execute([
        $fortId,
        $adminId,
        date('Y-m-d'),
        date('Y-m-d 08:30:00'),
        'in_progress',
        'Bi-weekly inspection and diagnostic servicing of Colombo Fort ticketing counter computer terminals and ticket printers.',
    ]);
    $v2Id = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO visit_attendee (visit_id, user_id) VALUES (?, ?), (?, ?)")->execute([
        $v2Id, $leadTechId,
        $v2Id, $tech3Id,
    ]);
    $db->prepare("
        INSERT INTO service_job (visit_id, asset_id, section_org_unit_id, job_number, comments)
        VALUES (?, ?, ?, 'JOB-202610-002', 'Ticketing PC internal dust cleaning, CPU thermal paste refresh, peripheral diagnostic checks.')
    ")->execute([$v2Id, $assetIds['SLR-PC-2024-001'], $fortId]);

    // Visit 3: Completed Visit (Maradana Central Signaling Node)
    $stmtVisit->execute([
        $maradanaId,
        $adminId,
        date('Y-m-d', strtotime('-5 days')),
        date('Y-m-d 09:00:00', strtotime('-5 days')),
        'completed',
        'Monthly preventive inspection of signaling switchgear, network bridges, and UPS conditioning units.',
    ]);
    $v3Id = (int) $db->lastInsertId();
    $db->prepare("INSERT INTO visit_attendee (visit_id, user_id) VALUES (?, ?), (?, ?)")->execute([
        $v3Id, $tech2Id,
        $v3Id, $leadTechId,
    ]);
    $db->prepare("
        INSERT INTO service_job (visit_id, asset_id, section_org_unit_id, job_number, comments)
        VALUES (?, ?, ?, 'JOB-202610-003', 'Checked all Ethernet patch cords, verified PoE voltages, firmware hashes confirmed intact.')
    ")->execute([$v3Id, $assetIds['SLR-UPS-2024-010'], $maradanaId]);

    echo "  [OK] Maintenance visits seeded: 3 visits (1 Scheduled, 1 In-Progress, 1 Completed) with attendees & service jobs\n";

    $db->commit();

    echo "\n--------------------------------------------------------\n";
    echo "Sample data successfully populated!\n";
    echo "========================================================\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    echo "[ERROR] Seeding failed: " . $e->getMessage() . "\n";
    exit(1);
}
