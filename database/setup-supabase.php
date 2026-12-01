<?php
declare(strict_types=1);

// Sets up the Supabase database from the terminal:
//   1. creates the tables and starter data (database/supabase.sql) if they are not there yet;
//   2. copies all data from the XAMPP lagalag database (MySQL must be running), but only while Supabase has no admin yet.
//      --replace-data copies it anyway and REPLACES everything in Supabase with the XAMPP data.
// Needs DATABASE_URL in .env (project root): the Supabase connection string with your real database password.
// Usage: C:\xampp\php\php.exe -d extension=pdo_pgsql database\setup-supabase.php [--replace-data]
if (PHP_SAPI !== 'cli') {
    exit('Run this from the command line.');
}
if (!in_array('pgsql', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "PHP has no PostgreSQL driver. Add -d extension=pdo_pgsql to the command.\n");
    exit(1);
}
$url = getenv('DATABASE_URL') ?: '';
$envFile = __DIR__ . '/../.env';
if ($url === '' && is_file($envFile) && preg_match('/^DATABASE_URL=(.+)$/m', (string) file_get_contents($envFile), $m)) {
    $url = trim($m[1]);
}
// Split by hand, not parse_url: the password may contain @ / # and is used exactly as typed.
if (!preg_match('#^postgres(?:ql)?://([^:/]+):(.*)@([^@/:]+):(\d+)/([^?\s]+)#', $url, $p) || str_contains($p[2], 'YOUR-DATABASE-PASSWORD')) {
    fwrite(STDERR, "Put DATABASE_URL=postgresql://USER:PASSWORD@HOST:PORT/postgres in .env, with your real database password.\n");
    exit(1);
}
[, $user, $password, $host, $port, $dbname] = $p;
$pg = new PDO("pgsql:host=$host;port=$port;dbname=$dbname;sslmode=require", $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

if ($pg->query("select to_regclass('public.admins')")->fetchColumn() === null) {
    $pg->exec((string) file_get_contents(__DIR__ . '/supabase.sql'));
    echo "Created the tables and starter data.\n";
} else {
    echo "The tables already exist, so database/supabase.sql was not run again.\n";
}

if (!in_array('--replace-data', $argv, true) && (int) $pg->query('select count(*) from admins')->fetchColumn() > 0) {
    echo "Supabase already has data, so nothing was copied. Add --replace-data to replace it with the XAMPP data.\n";
} else {
    try {
        require __DIR__ . '/export-supabase.php';
    } catch (mysqli_sql_exception $e) {
        fwrite(STDERR, "Could not read the XAMPP database ({$e->getMessage()}). Start MySQL (start.bat) and run this again to copy the data.\n");
        exit(1);
    }
    $pg->exec((string) file_get_contents(__DIR__ . '/saved/supabase-data.sql'));
    echo "Copied the XAMPP data into Supabase.\n";
}

$counts = $pg->query('select (select count(*) from admins) admins, (select count(*) from guests) guests, (select count(*) from reservations) reservations,
    (select count(*) from messages) messages, (select count(*) from units) units, (select count(*) from gallery_photos) gallery_photos')->fetch(PDO::FETCH_ASSOC);
echo 'Supabase now has: ' . http_build_query($counts, '', ', ') . "\n";
