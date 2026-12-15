<?php
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
use App\Model\{Database, Catalog, UserModel, ReservationModel};
use App\Service\{AccountMailer, ReservationNotifier};
date_default_timezone_set('America/Toronto');
// Save the Brevo request here so we can check the template and booking details without sending mail.
class ReservationMailSpy extends AccountMailer
{
    public array $payloads = [];
    public bool $fail = false;
    protected function brevoRequest(array $payload): bool
    {
        $this->payloads[] = $payload;
        return !$this->fail;
    }
}
$config = require __DIR__ . '/../config.example.php';
$config['mail']['transport'] = 'brevo';
$config['mail']['brevo_api_key'] = 'synthetic-not-a-key';
$db = Database::connect(['dsn'=>'sqlite::memory:','db_user'=>null,'db_password'=>null]);
Catalog::seedLocations($db);
Catalog::useDatabase($db);
$admin = (new UserModel($db))->register('Synthetic Admin', 'admin@example.test', 'SyntheticPassword123', 'SyntheticPassword123');
$db->prepare('INSERT INTO admin_users (user_id) VALUES (?)')->execute([$admin['id']]);
$mailer = new ReservationMailSpy($config);
$notifier = new ReservationNotifier($db, $mailer, $config);
$bookings = new ReservationModel($db);
$checks=0;
$check = static function(bool $ok, string $message) use (&$checks): void {
    if (!$ok) { throw new RuntimeException($message); }
    $checks++;
};
foreach (['en'=>[9,15,17], 'fr'=>[10,16,18]] as $language=>$ids) {
    $mailer->payloads=[];
    $code=$bookings->book(['location_id'=>1,'seating'=>'indoor','date'=>date('Y-m-d',strtotime('+1 day')),'time'=>'18:00','guests'=>2,'name'=>'Synthetic Guest','email'=>'guest@example.test','phone'=>'','requests'=>'Window please'], 'synthetic-owner');
    $notifier->changed(null,$code,$language);
    $row=$notifier->snapshot($code);
    $check(count($mailer->payloads)===1, 'Main booking creation notifies only customer');
    $check($mailer->payloads[0]['to'][0]['email']==='guest@example.test','Customer recipient');
    $params=$mailer->payloads[0]['params'];
    $check($params['reservation_code']===$code && $params['location']==='Le Plateau' && $params['guests']===2,'Stored booking parameters');
    $notifier->changed($row,(int)$row['id'],$language);
    $check(count($mailer->payloads)===1,'No-op edit does not email');
    $db->prepare('UPDATE reservations SET guests=3 WHERE id=?')->execute([$row['id']]);
    $notifier->changed($row,(int)$row['id'],$language);
    $row=$notifier->snapshot($code);
    $check(count($mailer->payloads)===2 && $mailer->payloads[1]['params']['guests']===3,'Edit email contains new data');
    $check($mailer->payloads[1]['to'][0]['email']==='guest@example.test','Edit goes only to client');
    $check(str_contains($mailer->payloads[1]['params']['reservations_url'],'/reservations?'),'Customer reservations link');
    $bookings->cancel((int)$row['id'],'synthetic-owner');
    $notifier->changed($row,(int)$row['id'],$language);
    $check(array_column($mailer->payloads,'templateId')===$ids,'Language-specific Brevo IDs match routing policy');
    $cancelled=$notifier->snapshot($code);
    $bookings->cancel((int)$row['id'],'synthetic-owner');
    $notifier->changed($cancelled,(int)$row['id'],$language);
    $check(count($mailer->payloads)===3,'Repeated cancellation does not email');
}
foreach (['en'=>[19,11,13], 'fr'=>[20,12,14]] as $language=>$ids) {
    $mailer->payloads=[];
    $code=$bookings->book(['location_id'=>1,'seating'=>'indoor','date'=>date('Y-m-d',strtotime('+3 days')),'time'=>'18:00','guests'=>2,'name'=>'Client Guest','email'=>'attendee@example.test','phone'=>'','requests'=>''], 'synthetic-owner');
    $notifier->changed(null,$code,$language,true);
    $row=$notifier->snapshot($code);
    $db->prepare('UPDATE reservations SET guests=4 WHERE id=?')->execute([$row['id']]);
    $notifier->changed($row,(int)$row['id'],$language,true);
    $row=$notifier->snapshot($code);
    $bookings->cancel((int)$row['id'],'synthetic-owner');
    $notifier->changed($row,(int)$row['id'],$language,true);
    $check(array_column($mailer->payloads,'templateId')===$ids,'Admin actions use admin create/edit/cancel templates');
    $check(count($mailer->payloads)===3 && array_unique(array_map(fn($p)=>$p['to'][0]['email'],$mailer->payloads))===['attendee@example.test'],'Every admin action emails only the attendee');
}
$mailer->payloads=[];
$adminCode=$bookings->book(['location_id'=>1,'seating'=>'indoor','date'=>date('Y-m-d',strtotime('+2 days')),'time'=>'18:00','guests'=>2,'name'=>'Admin Guest','email'=>'guest@example.test','phone'=>'','requests'=>''], 'synthetic-owner');
$notifier->changed(null,$adminCode,'en',true);
$check(count($mailer->payloads)===1 && $mailer->payloads[0]['templateId']===19 && $mailer->payloads[0]['to'][0]['email']==='guest@example.test','Admin-created booking sends admin-booking template only to attending client');
$check(str_contains($mailer->payloads[0]['params']['reservations_url'],'/reservations?'),'Admin-created client email links to customer reservations');
$mailer->payloads=[];
$notifier->changed(null,$adminCode,'fr',true);
$check(count($mailer->payloads)===1 && $mailer->payloads[0]['templateId']===20 && $mailer->payloads[0]['to'][0]['email']==='guest@example.test','French admin-booking template goes only to attending client');
$mailer->fail=true;
$db->prepare("UPDATE reservations SET status='Confirmed' WHERE id=?")->execute([$row['id']]);
$before=$notifier->snapshot($code);
$bookings->cancel((int)$row['id'],'synthetic-owner');
$notifier->changed($before,(int)$row['id'],'en');
$check($notifier->snapshot($code)['status']==='Cancelled','Delivery failure leaves committed cancellation intact');
echo "Passed $checks reservation email checks; no network mail sent.\n";
