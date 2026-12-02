<?php
namespace App\Console\Commands;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
class RaCreateAdmin extends Command {
 protected $signature='repair-access:create-admin {email}';
 protected $description='Create or promote an existing account to Repair Access super admin';
 public function handle():int {$email=$this->argument('email');if(!filter_var($email,FILTER_VALIDATE_EMAIL)){$this->error('Invalid email address');return self::FAILURE;}$name=$this->ask('Administrator name','Platform Administrator');$password=$this->secret('New strong password (at least 12 characters)');if(!$password||strlen($password)<12){$this->error('Password must have at least 12 characters');return self::FAILURE;}$user=User::firstOrNew(['email'=>$email]);$user->name=$name;$user->password=Hash::make($password);$user->ra_role='super_admin';$user->ra_shop_id=null;$user->ra_status='active';$user->save();$this->info('Super Admin created/updated.');return self::SUCCESS;}
}