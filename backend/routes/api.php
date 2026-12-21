<?php

declare(strict_types=1);

/**
 * SLR ICT Support & Maintenance Management System
 * Master REST API Routing Loader
 */

use App\Core\Router;

return function (Router $router): void {
    // 1. Authentication Domain
    (require __DIR__ . '/auth.php')($router);

    // 2. Overview & Analytics Domain
    (require __DIR__ . '/overview.php')($router);

    // 3. Tickets Domain (Submission, Triage, Review, Reassignments, Common Problems)
    (require __DIR__ . '/tickets.php')($router);

    // 4. Assets Domain (Unit assets, Global hardware registry, Asset categories)
    (require __DIR__ . '/assets.php')($router);

    // 5. Maintenance Domain (Visits, Preventive service jobs, Service types)
    (require __DIR__ . '/maintenance.php')($router);

    // 6. Personnel Domain (AO/BO directory, Technicians, Org units)
    (require __DIR__ . '/personnel.php')($router);

    // 7. User notifications
    (require __DIR__ . '/notifications.php')($router);

    // 8. Branch network package management
    (require __DIR__ . '/network.php')($router);
};
