<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Backup,CustomField,LoanPolicy,OptionItem,Role,Setting,Title,User};
use App\Services\SweepService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\{Rule,ValidationException};
class SettingsController extends Controller {
 private function superOnly(){ abort_unless(auth()->user()->isSuperAdmin(),403); }
 public function index(Request $request){ $this->superOnly();
  LoanPolicy::ensureDefaults(); OptionItem::ensureDefaults();
  foreach(Role::all() as $r){
    LoanPolicy::firstOrCreate(['holder_key'=>'role:'.$r->id],
      ['role_id'=>$r->id,'label'=>$r->name]+collect(LoanPolicy::defaults()['staff'])->except('label')->all()
      +['auto_suspend_dues'=>true,'auto_suspend_overdue'=>true,'manual_due_amounts'=>[500,1000,2000,5000]]);
  }
  return view('settings.index',['tab'=>$request->get('tab','institution'),
   'institution'=>['name'=>Setting::get('institution_name','جامعة المستقبل'),'email'=>Setting::get('institution_email','library@future.edu.ye'),
     'phone'=>Setting::get('institution_phone','+967 771 403 892'),'address'=>Setting::get('institution_address',''),
     'website'=>Setting::get('institution_website',''),'timezone'=>Setting::get('timezone','Asia/Aden'),
     'currency'=>Setting::get('currency','ريال')],
   'policies'=>LoanPolicy::orderBy('id')->get(),
   'breakdown'=>SweepService::suspendedBreakdown(),
   'optionLists'=>collect(OptionItem::LISTS)->map(fn($v,$k)=>['label'=>$v[0],'used_in'=>$v[1],
     'items'=>OptionItem::where('list_key',$k)->orderBy('sort_order')->get()]),
   'roles'=>Role::withCount('users')->orderBy('id')->get(),
   'bookFields'=>CustomField::where('user_type','book')->orderBy('sort_order')->get(),
   'labelCfg'=>[
     'width'=>(int)Setting::get('label_width_mm',60),
     'height'=>(int)Setting::get('label_height_mm',32),
     'per_row'=>(int)Setting::get('labels_per_row',3),
     'per_page'=>(int)Setting::get('labels_per_page',24),
   ],
   'backups'=>Backup::with('creator')->latest()->get()]);
 }
 public function updateLabelSettings(Request $request){ $this->superOnly();
  $d=$request->validate([
   'label_width_mm'=>['required','integer','min:30','max:120'],
   'label_height_mm'=>['required','integer','min:20','max:80'],
   'labels_per_row'=>['required','integer','min:1','max:6'],
   'labels_per_page'=>['required','integer','min:1','max:60'],
  ]);
  $gap=3;
  $maxW=194; // A4 width (210mm) - 2 * 8mm margin
  $maxH=281; // A4 height (297mm) - 2 * 8mm margin
  $reqW=$d['label_width_mm']*$d['labels_per_row'] + max(0,$d['labels_per_row']-1)*$gap;
  if($reqW>$maxW){
    throw ValidationException::withMessages(['label_width_mm'=>"العرض الإجمالي للصف ({$reqW} مم) يتجاوز عرض الطباعة المتاح على ورق A4 ({$maxW} مم). قلّل عرض الملصق أو عدد الملصقات في الصف."]);
  }
  $rows=(int)ceil($d['labels_per_page']/$d['labels_per_row']);
  $reqH=$d['label_height_mm']*$rows + max(0,$rows-1)*$gap;
  if($reqH>$maxH){
    throw ValidationException::withMessages(['labels_per_page'=>"الارتفاع الإجمالي للصفحة ({$rows} صفوف = {$reqH} مم) يتجاوز ارتفاع الطباعة المتاح على ورق A4 ({$maxH} مم). قلّل ارتفاع الملصق أو عدد الملصقات في الصفحة."]);
  }
  foreach($d as $k=>$v) Setting::set($k,(string)$v);
  AuditLog::record('settings.labels_updated',null,$d);
  return back()->with('success','حُفظت إعدادات مقاس الملصق وعدد الملصقات في الصفحة.');
 }
 public function updateInstitution(Request $request){ $this->superOnly();
  $d=$request->validate(['institution_name'=>['required','string','max:255'],'institution_email'=>['nullable','email'],
   'institution_phone'=>['nullable','string','max:40'],'institution_address'=>['nullable','string','max:255'],
   'institution_website'=>['nullable','url'],'timezone'=>['nullable','timezone'],'currency'=>['nullable','string','max:20']]);
  foreach($d as $k=>$v){
    if(in_array($k,['timezone','currency'],true) && empty($v)) continue;
    Setting::set($k,$v ?? '');
  }
  AuditLog::record('settings.updated',null,$d);
  return back()->with('success','حُفظت بيانات المؤسسة وانعكس الاسم في الشريط العلوي والدخول واللوحة.');
 }
 public function addOption(Request $request){ $this->superOnly();
  $d=$request->validate(['list_key'=>['required',Rule::in(array_keys(OptionItem::LISTS))],'value'=>['required','string','max:255']]);
  OptionItem::firstOrCreate(['list_key'=>$d['list_key'],'value'=>trim($d['value'])],
    ['sort_order'=>OptionItem::where('list_key',$d['list_key'])->max('sort_order')+1]);
  return back()->with('success','أُضيف العنصر إلى القائمة المرنة.');
 }
 public function renameOption(Request $request, OptionItem $item){ $this->superOnly();
  $d=$request->validate(['value'=>['required','string','max:255']]);
  $val=trim($d['value']);
  if(OptionItem::where('list_key',$item->list_key)->where('value',$val)->where('id','!=',$item->id)->exists())
    return back()->withErrors(['value'=>'هذا العنصر موجود بالفعل في القائمة.']);
  $old=$item->value;
  DB::transaction(function() use($item,$old,$val){
    $item->update(['value'=>$val]);
    if($old!==$val){
      if($item->list_key==='subjects'){
        User::where('user_type','doctor')->whereNotNull('subjects')->get()->each(function(User $doc) use($old,$val){
          $subs=$doc->subjects??[];
          if(in_array($old,$subs,true)){
            $updated=array_values(array_unique(array_map(fn($s)=>$s===$old?$val:$s,$subs)));
            $doc->update(['subjects'=>$updated]);
          }
        });
      } elseif($item->list_key==='acq_sources'){
        Title::where('acq_source',$old)->update(['acq_source'=>$val]);
      }
    }
    AuditLog::record('option.renamed',$item,['list_key'=>$item->list_key,'old'=>$old,'new'=>$val]);
  });
  return back()->with('success','أُعيدت تسمية العنصر.');
 }
 public function deleteOption(OptionItem $item){ $this->superOnly(); $item->delete();
  return back()->with('success','حُذف العنصر من القائمة.'); }
 public function createBackup(){ $this->superOnly();
  $name='fihristak-backup-'.now()->format('Ymd-His').'.json';
  $tables=['users','roles','categories','titles','copies','retired_barcodes','loans','loan_requests','dues','damage_records','write_offs',
    'lost_found_items','ebook_sections','ebooks','authorities','option_items','settings','loan_policies','custom_fields',
    'custom_field_values','title_custom_values','member_notifications','shelf_audit_sessions','shelf_audit_scans','audit_logs'];
  $data=['exported_at'=>now()->toIso8601String(),'institution'=>Setting::institutionName(),'tables'=>[]];
  foreach($tables as $t){ try{ $data['tables'][$t]=\Illuminate\Support\Facades\DB::table($t)->get()
    ->map(fn($r)=>collect((array)$r)->except(['password','remember_token'])->all())->all(); }catch(\Throwable $e){ $data['tables'][$t]=[]; } }
  $json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
  Storage::disk('local')->put('backups/'.$name,$json);
  $b=Backup::create(['name'=>$name,'path'=>'backups/'.$name,'size_bytes'=>strlen($json),'created_by'=>auth()->id()]);
  AuditLog::record('backup.created',$b,['size'=>$b->size_bytes]);
  return back()->with('success','أُنشئت نسخة احتياطية حقيقية (تصدير JSON لكل الجداول بلا كلمات مرور) وحجمها '.round($b->size_bytes/1024,1).'KB — نزّلها من القائمة.');
 }
 public function downloadBackup(Backup $backup){ $this->superOnly();
  abort_unless(Storage::disk('local')->exists($backup->path),404);
  return Storage::disk('local')->download($backup->path,$backup->name);
 }
}
