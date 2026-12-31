<?php

/* Accounts and simulated units of the test lab (scripts/test-lab.sh). Refuses any database that is not the lab's own. */

use App\Models\Company;
use App\Models\Firewall;
use App\Models\User;
use App\Services\FirewallHttpOptions;
use Illuminate\Contracts\Console\Kernel;

$lab = getenv('LAB_DIR');
require $lab.'/app/vendor/autoload.php';
$app = require $lab.'/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('app.env') !== 'local' || config('database.connections.sqlite.database') !== $lab.'/lab.sqlite' || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "this is not the test lab\n");
    exit(1);
}
$group = Company::create(['name' => 'Lab group']);
$other = Company::create(['name' => 'Other group']);
foreach ([['admin1', 'admin', null], ['admin2', 'admin', null], ['groupadmin', 'admin', $group->id], ['operator', 'user', $group->id], ['readonly', 'readonly', $group->id], ['stranger', 'admin', $other->id]] as [$n, $role, $c]) {
    $u = User::create(['name' => $n, 'email' => "{$n}@lab.example", 'password' => getenv('LAB_PASSWORD'), 'role' => $role, 'company_id' => $c]);
    $u->forceFill(['email_verified_at' => now()])->save();
}
$pin = FirewallHttpOptions::pinFromCertificate((string) file_get_contents("$lab/unit.crt"));
foreach ([['lab-144-a', 9441, true], ['lab-144-b', 9442, false], ['lab-143', 9443, false]] as [$n, $port, $isLab]) {
    $fw = Firewall::create(['name' => $n, 'netgate_id' => $n, 'url' => "https://127.0.0.1:{$port}", 'api_key' => getenv('LAB_KEY'), 'api_secret' => getenv('LAB_SECRET'), 'os_type' => 'durgfw', 'company_id' => $group->id, 'tls_public_key_pin' => $pin]);
    $fw->forceFill(['is_lab' => $isLab])->save();
}
echo "seeded\n";
