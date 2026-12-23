<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/config.php';

$dbHost = strtolower(API_DB_HOST);
if (!in_array($dbHost, ['localhost', '127.0.0.1'], true) || API_DB_NAME !== 'assonora') {
    fwrite(STDERR, "Demo data seeding is restricted to the local 'assonora' database.\n");
    exit(1);
}
$demoPassword = getenv('ASSONORA_DEMO_PASSWORD') ?: '';
if (strlen($demoPassword) < 12) {
    fwrite(STDERR, "Set ASSONORA_DEMO_PASSWORD to a unique password of at least 12 characters before running this script.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$connection = new mysqli(API_DB_HOST, API_DB_USER, API_DB_PASSWORD, API_DB_NAME, API_DB_PORT);
$connection->set_charset('utf8mb4');

/** @param list<mixed> $values */
function seed_run(mysqli $connection, string $sql, string $types = '', array $values = []): mysqli_stmt
{
    $statement = $connection->prepare($sql);
    if ($types !== '') {
        $references = [];
        foreach ($values as $index => &$value) {
            $references[$index] = &$value;
        }
        unset($value);
        $statement->bind_param($types, ...$references);
    }
    $statement->execute();
    return $statement;
}

function seed_existing_id(mysqli $connection, string $sql, string $types, array $values): ?int
{
    $row = seed_run($connection, $sql, $types, $values)->get_result()->fetch_assoc();
    return $row ? (int)$row['id'] : null;
}

function seed_user(mysqli $connection, string $name, string $email, string $phone, string $role, string $password): int
{
    $existing = seed_run($connection, 'SELECT id, role FROM users WHERE email = ?', 's', [$email])->get_result()->fetch_assoc();
    if ($existing) {
        if ($existing['role'] !== $role) {
            throw new RuntimeException('A demo email is already used by a different account type: ' . $email);
        }
        return (int)$existing['id'];
    }
    seed_run(
        $connection,
        'INSERT INTO users (full_name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, ?, \'active\')',
        'sssss', [$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $role]
    );
    return (int)$connection->insert_id;
}

$categories = [];
foreach (seed_run($connection, 'SELECT id, slug FROM service_categories')->get_result()->fetch_all(MYSQLI_ASSOC) as $category) {
    $categories[$category['slug']] = (int)$category['id'];
}

$serviceDefinitions = [
    'electrician' => [['Fan installation', 'Ceiling fan installation and replacement.'], ['Wiring repair', 'Home wiring fault diagnosis and repair.'], ['Switchboard repair', 'Repair or replace a faulty switchboard.']],
    'plumber' => [['Tap repair', 'Repair leaking or damaged taps.'], ['Pipe leak repair', 'Find and repair household pipe leaks.']],
    'carpenter' => [['Door repair', 'Adjust and repair doors and fittings.'], ['Furniture assembly', 'Assemble or repair household furniture.']],
    'mechanic' => [['Two-wheeler service', 'Routine motorcycle and scooter servicing.'], ['Vehicle diagnosis', 'Inspect a vehicle and explain repair needs.']],
    'tailor' => [['Clothing alteration', 'Alter and repair everyday clothing.'], ['Custom stitching', 'Stitch clothing to customer measurements.']],
    'painter' => [['Room painting', 'Prepare and paint an interior room.'], ['Wall touch-up', 'Repair and repaint small damaged areas.']],
    'cleaning' => [['Home cleaning', 'General cleaning for a home.'], ['Deep cleaning', 'Detailed cleaning for kitchens and bathrooms.']],
    'gardening' => [['Garden maintenance', 'Regular trimming, weeding and garden care.'], ['Planting service', 'Plant and arrange garden plants.']],
    'other-services' => [['Home appliance setup', 'Set up selected household appliances.']],
];
$serviceIds = [];
foreach ($serviceDefinitions as $slug => $definitions) {
    if (!isset($categories[$slug])) {
        continue;
    }
    foreach ($definitions as [$name, $description]) {
        seed_run($connection, 'INSERT INTO services (category_id, name, description) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE description = VALUES(description), is_active = 1', 'iss', [$categories[$slug], $name, $description]);
        $serviceIds[$slug][$name] = seed_existing_id($connection, 'SELECT id FROM services WHERE category_id = ? AND name = ?', 'is', [$categories[$slug], $name]);
    }
}

$providerDefinitions = [
    ['Rohan Naik', 'rohan.provider@assonora.test', '+919876543210', 'Assonora, Goa', 'electrician', 8, 'Careful electrical installation and repair for homes around Assonora.', 'verified', [['Fan installation', 500, 'fixed'], ['Wiring repair', 800, 'starting_from'], ['Switchboard repair', 350, 'fixed']]],
    ['Suresh Pai', 'suresh.provider@assonora.test', '+919876543211', 'Assonora and Parra', 'plumber', 10, 'Reliable plumbing repairs, tap installation and leak checks.', 'verified', [['Tap repair', 300, 'fixed'], ['Pipe leak repair', 600, 'starting_from']]],
    ['Mahesh Shetye', 'mahesh.provider@assonora.test', '+919876543212', 'Assonora, Goa', 'carpenter', 7, 'Furniture fitting and practical carpentry for local homes.', 'verified', [['Door repair', 550, 'starting_from'], ['Furniture assembly', 700, 'fixed']]],
    ['Ajay Naik', 'ajay.provider@assonora.test', '+919876543213', 'Assonora and Mapusa', 'mechanic', 9, 'Two-wheeler maintenance and clear repair advice.', 'verified', [['Two-wheeler service', 900, 'starting_from'], ['Vehicle diagnosis', 250, 'fixed']]],
    ['Asha Kamat', 'asha.provider@assonora.test', '+919876543214', 'Assonora, Goa', 'tailor', 6, 'Clothing alterations and custom stitching.', 'verified', [['Clothing alteration', 250, 'starting_from'], ['Custom stitching', 850, 'starting_from']]],
    ['Kavita Dessai', 'kavita.provider@assonora.test', '+919876543215', 'Assonora and nearby villages', 'painter', 11, 'Interior painting with careful preparation and clean finishes.', 'verified', [['Room painting', 1800, 'starting_from'], ['Wall touch-up', 400, 'fixed']]],
    ['Meena Fernandes', 'meena.provider@assonora.test', '+919876543216', 'Assonora, Goa', 'cleaning', 5, 'Friendly home cleaning and detailed kitchen and bathroom cleaning.', 'verified', [['Home cleaning', 700, 'starting_from'], ['Deep cleaning', 1500, 'starting_from']]],
    ['Nilesh Gaonkar', 'nilesh.provider@assonora.test', '+919876543217', 'Assonora, Goa', 'gardening', 4, 'Garden upkeep, planting and small outdoor improvements.', 'verified', [['Garden maintenance', 500, 'starting_from'], ['Planting service', 350, 'fixed']]],
    ['Rahul Sawant', 'rahul.provider@assonora.test', '+919876543218', 'Assonora, Goa', 'other-services', 3, 'Household setup and practical help around the home.', 'pending', [['Home appliance setup', 450, 'starting_from']]],
];

$providers = [];
$connection->begin_transaction();
try {
    foreach ($providerDefinitions as [$name, $email, $phone, $area, $slug, $experience, $bio, $verification, $offerings]) {
        $userId = seed_user($connection, $name, $email, $phone, 'provider', $demoPassword);
        seed_run(
            $connection,
            'INSERT INTO provider_profiles (user_id, business_name, bio, experience_years, service_area, verification_status, availability_status)
             VALUES (?, ?, ?, ?, ?, ?, \'available\')
             ON DUPLICATE KEY UPDATE business_name = VALUES(business_name), bio = VALUES(bio), experience_years = VALUES(experience_years), service_area = VALUES(service_area), verification_status = VALUES(verification_status)',
            'ississ', [$userId, $name . ' Services', $bio, $experience, $area, $verification]
        );
        $providers[$slug] = ['id' => $userId, 'name' => $name, 'services' => []];
        foreach ($offerings as [$serviceName, $rate, $rateType]) {
            $serviceId = $serviceIds[$slug][$serviceName] ?? null;
            if ($serviceId === null) {
                continue;
            }
            seed_run(
                $connection,
                'INSERT INTO provider_services (provider_id, service_id, rate, rate_type, is_active)
                 VALUES (?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE rate = VALUES(rate), rate_type = VALUES(rate_type), is_active = 1',
                'iids', [$userId, $serviceId, $rate, $rateType]
            );
            $providerServiceId = seed_existing_id($connection, 'SELECT id FROM provider_services WHERE provider_id = ? AND service_id = ?', 'ii', [$userId, $serviceId]);
            $providers[$slug]['services'][$serviceName] = ['id' => $providerServiceId, 'rate' => $rate];
        }
    }

    $customerId = seed_user($connection, 'Anita Demo', 'customer.demo@assonora.test', '+919876543299', 'customer', $demoPassword);
    $bookingDefinitions = [
        ['ASO-DEMO-001', 'electrician', 'Fan installation', 'The bedroom ceiling fan is making a noise.', 'House 14, Main Road, Assonora', 2, 'requested'],
        ['ASO-DEMO-002', 'plumber', 'Tap repair', 'The kitchen tap is leaking slowly.', 'Near Assonora market', 3, 'accepted'],
        ['ASO-DEMO-003', 'carpenter', 'Door repair', 'The front door does not close properly.', 'Parra, Goa', -1, 'in_progress'],
        ['ASO-DEMO-004', 'mechanic', 'Two-wheeler service', 'Scooter service and brake check.', 'Assonora bus stand', -3, 'completed'],
        ['ASO-DEMO-005', 'cleaning', 'Deep cleaning', 'Kitchen and bathroom deep cleaning.', 'Assonora, Goa', -5, 'completed'],
        ['ASO-DEMO-006', 'tailor', 'Clothing alteration', 'Please shorten two pairs of trousers.', 'Assonora, Goa', -2, 'cancelled'],
        ['ASO-DEMO-007', 'painter', 'Wall touch-up', 'Small paint repair near the living room window.', 'Assonora, Goa', 4, 'requested'],
        ['ASO-DEMO-008', 'gardening', 'Garden maintenance', 'Trim plants and clear weeds at the front garden.', 'Assonora, Goa', 5, 'requested'],
    ];
    $bookingIds = [];
    foreach ($bookingDefinitions as [$code, $slug, $serviceName, $description, $address, $dayOffset, $status]) {
        $provider = $providers[$slug];
        $providerService = $provider['services'][$serviceName] ?? null;
        if (!$providerService) {
            continue;
        }
        $bookingId = seed_existing_id($connection, 'SELECT id FROM bookings WHERE booking_code = ?', 's', [$code]);
        if ($bookingId === null) {
            $appointment = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify(($dayOffset >= 0 ? '+' : '') . $dayOffset . ' days')->setTime(10, 0);
            $rate = (float)$providerService['rate'];
            seed_run(
                $connection,
                'INSERT INTO bookings (booking_code, customer_id, provider_id, provider_service_id, problem_description, service_address, preferred_at, agreed_rate, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                'siiisssds', [$code, $customerId, $provider['id'], $providerService['id'], $description, $address, $appointment->format('Y-m-d H:i:s'), $rate, $status]
            );
            $bookingId = (int)$connection->insert_id;
        }
        $bookingIds[$code] = $bookingId;
    }

    $reviewDefinitions = [
        ['ASO-DEMO-004', 'mechanic', 5, 'Clear explanation, fair price and the scooter was ready on time.'],
        ['ASO-DEMO-005', 'cleaning', 5, 'Very thorough work. The kitchen looks great.'],
    ];
    foreach ($reviewDefinitions as [$bookingCode, $slug, $rating, $text]) {
        $bookingId = $bookingIds[$bookingCode] ?? null;
        if ($bookingId === null || seed_existing_id($connection, 'SELECT id FROM reviews WHERE booking_id = ?', 'i', [$bookingId]) !== null) {
            continue;
        }
        seed_run($connection, 'INSERT INTO reviews (booking_id, customer_id, provider_id, rating, review_text) VALUES (?, ?, ?, ?, ?)', 'iiiis', [$bookingId, $customerId, $providers[$slug]['id'], $rating, $text]);
    }

    $reportDefinitions = [
        ['ASR-DEMO-001', 'streetlight', 'Streetlight out near the community hall', 'The streetlight has not been working for two evenings.', 'Main road, near the community hall', 'in_progress', 'The local maintenance team has been notified.'],
        ['ASR-DEMO-002', 'water_supply', 'Low water pressure on our lane', 'Several homes on this lane have low water pressure in the morning.', 'Palm Grove lane, Assonora', 'submitted', null],
        ['ASR-DEMO-003', 'garbage', 'Collection missed this morning', 'The usual collection did not reach our street today.', 'Near Assonora market', 'resolved', 'Collection was completed this afternoon.'],
    ];
    foreach ($reportDefinitions as [$code, $category, $title, $description, $location, $status, $update]) {
        $reportId = seed_existing_id($connection, 'SELECT id FROM community_reports WHERE report_code = ?', 's', [$code]);
        if ($reportId === null) {
            seed_run(
                $connection,
                'INSERT INTO community_reports (report_code, user_id, category, title, description, location, status, admin_update)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                'sissssss', [$code, $customerId, $category, $title, $description, $location, $status, $update]
            );
            $reportId = (int)$connection->insert_id;
        }
        if (seed_existing_id($connection, 'SELECT id FROM notifications WHERE user_id = ? AND notification_type = ? AND reference_id = ?', 'isi', [$customerId, 'community_report_updated', $reportId]) === null && $update !== null) {
            seed_run($connection, 'INSERT INTO notifications (user_id, title, message, notification_type, reference_id) VALUES (?, ?, ?, ?, ?)', 'isssi', [$customerId, 'Community report update', 'There is an update to ' . $code . '.', 'community_report_updated', $reportId]);
        }
    }

    foreach ($providers as $provider) {
        $viewCount = (int)seed_run($connection, 'SELECT COUNT(*) AS total FROM provider_profile_views WHERE provider_id = ?', 'i', [$provider['id']])->get_result()->fetch_assoc()['total'];
        if ($viewCount === 0) {
            for ($day = 0; $day < 12; $day++) {
                $viewedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-' . ($day * 2) . ' hours')->format('Y-m-d H:i:s');
                seed_run($connection, 'INSERT INTO provider_profile_views (provider_id, viewer_user_id, viewed_at) VALUES (?, ?, ?)', 'iis', [$provider['id'], $customerId, $viewedAt]);
            }
        }
    }

    $connection->commit();
    fwrite(STDOUT, "Demo data is ready in the local 'assonora' database.\n");
    fwrite(STDOUT, 'Providers: ' . count($providers) . ' (8 approved, 1 awaiting review); services: ' . array_sum(array_map('count', $serviceIds)) . "; bookings: " . count($bookingIds) . "; reports: " . count($reportDefinitions) . ".\n");
    fwrite(STDOUT, 'Use admin@test.com for admin. Demo provider accounts and customer.demo@assonora.test use the password you supplied in ASSONORA_DEMO_PASSWORD.' . PHP_EOL);
} catch (Throwable $exception) {
    $connection->rollback();
    fwrite(STDERR, 'Demo data was not completed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
