<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use App\Models\Access\SysPermission;
class PermissionCatalogSeeder extends Seeder {
 public function run(): void {
  $modules=['clients','branches','loans','loan_products','repayments','savings','savings_products','accounting','payments','tenants'];
  foreach($modules as $module) foreach(['view','create','update','delete'] as $action)
   SysPermission::query()->firstOrCreate(['name'=>"$module.$action"],['module'=>$module,'description'=>ucwords(str_replace('_',' ',"$module $action"))]);
  foreach(['loans.approve','loans.disburse','repayments.reverse','accounting.post','accounting.reverse','payments.reconcile','reports.export'] as $name)
   SysPermission::query()->firstOrCreate(['name'=>$name],['module'=>strstr($name,'.',true),'description'=>ucwords(str_replace(['.','_'],' ',$name))]);
 }
}
