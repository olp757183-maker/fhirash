<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Authority,Category,Copy,CustomField,OptionItem,RetiredBarcode,Setting,Title,TitleCustomValue};
use App\Support\Isbn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\{Rule,ValidationException};
class BookController extends Controller {
 private function staff(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('books.manage'),403); }
 private function superOnly(){ abort_unless(auth()->user()->isSuperAdmin(),403); }
 private function viewer(){ abort_unless(auth()->user()->hasModule('books'),403); }
 public function index(Request $request){
  $this->viewer(); $staff=auth()->user()->isStaff()||auth()->user()->hasPermission('books.manage');
  $titles=Title::with('category')->withCount(['copies','copies as available_count'=>fn($q)=>$q->where('status','available')])
   ->search($request->q)
   ->when($request->category_id,fn($q)=>$q->where('category_id',$request->category_id))
   ->when($request->status,fn($q)=>$q->where('status',$request->status))
   ->latest()->paginate(30)->withQueryString();
  $fields=CustomField::where('user_type','book')->where('active',true)->orderBy('sort_order')->get();
  foreach($titles as $t) $t->custom_map=$t->customValues()->pluck('value','custom_field_id');
  return view('books.index',['titles'=>$titles,'staff'=>$staff,'categories'=>Category::orderBy('dewey')->get(),'fields'=>$fields]);
 }
 public function create(){ $this->staff(); return view('books.form',['title'=>null,'categories'=>Category::orderBy('dewey')->get(),
   'acqSources'=>OptionItem::values('acq_sources'),'fields'=>CustomField::where('user_type','book')->where('active',true)->orderBy('sort_order')->get()]); }
 public function edit(Title $title){ $this->staff(); return view('books.form',['title'=>$title,'categories'=>Category::orderBy('dewey')->get(),
   'acqSources'=>OptionItem::values('acq_sources'),'fields'=>CustomField::where('user_type','book')->where('active',true)->orderBy('sort_order')->get(),
   'values'=>$title->customValues()->pluck('value','custom_field_id')]); }
 private function validateBook(Request $request, ?Title $title=null): array {
  $rules=['title'=>['required','string','max:255'],'title_en'=>['nullable','string','max:255'],
   'author'=>['required','string','max:255'],'author_en'=>['nullable','string','max:255'],
   'category_id'=>['required','exists:categories,id'],'isbn'=>['nullable','string','max:32'],
   'barcode'=>['nullable','string','max:40',Rule::unique('titles','barcode')->ignore($title?->id)],
   'copies'=>['required','integer','min:1','max:500'],'shelf'=>['nullable','string','max:32'],
   'dewey_code'=>['nullable','string','max:32'],'publish_year'=>['nullable','integer','min:1000','max:2100'],
   'publisher'=>['nullable','string','max:255'],'acq_source'=>['nullable','string','max:100'],'acq_from'=>['nullable','string','max:255'],
   'purchase_price'=>['nullable','integer','min:0'],'replacement_price'=>['required','integer','min:0'],
   'status'=>['nullable',Rule::in(array_keys(Title::STATUSES))],'internal_only'=>['nullable','boolean'],
   'cover_image'=>['nullable','image','max:5120'],'custom'=>['nullable','array']];
  foreach(CustomField::where('user_type','book')->where('active',true)->get() as $f){
    $r=[$f->required?'required':'nullable']; $r[]=match($f->type){'number'=>'numeric','date'=>'date',default=>'string'};
    if($f->type==='select'&&$f->options) $r[]=Rule::in($f->options);
    $rules['custom.'.$f->key]=$r;
  }
  $validated=$request->validate($rules);
  try {
    $normalized=Isbn::normalize($validated['isbn']??null);
  } catch(\InvalidArgumentException $e){
    throw ValidationException::withMessages(['isbn'=>$e->getMessage()]);
  }
  if($normalized!==null){
    $dup=Title::where('isbn',$normalized)->when($title,fn($q)=>$q->where('id','!=',$title->id))->first();
    if($dup) throw ValidationException::withMessages(['isbn'=>"يوجد عنوان مسجّل بالفعل بهذا الـ ISBN («{$dup->title}»)؛ أضف النسخ إلى العنوان الموجود بدل إنشاء سجل مكرر."]);
  }
  $validated['isbn']=$normalized;
  return $validated;
 }
 private function saveCustom(Title $title, array $data): void {
  foreach(CustomField::where('user_type','book')->where('active',true)->get() as $f){
    if(array_key_exists($f->key,$data['custom']??[]))
      TitleCustomValue::updateOrCreate(['title_id'=>$title->id,'custom_field_id'=>$f->id],['value'=>$data['custom'][$f->key]]);
  }
 }
 private function nextCopyBarcode(string $prefix, int &$seq): string {
  do { $seq++; $bc=$prefix.'-'.str_pad((string)$seq,2,'0',STR_PAD_LEFT); }
  while(Copy::withTrashed()->where('barcode',$bc)->exists() || RetiredBarcode::where('barcode',$bc)->exists());
  return $bc;
 }
 private function ensureAuthority(string $type, string $name, ?string $nameEn=null): void {
  $existing=Authority::withTrashed()->where('type',$type)->where('name',$name)->first();
  if($existing){ if($existing->trashed()) $existing->restore(); return; }
  Authority::create(['type'=>$type,'name'=>$name,'name_en'=>$nameEn,'status'=>'pending']);
 }
 public function store(Request $request){
  $this->staff(); $data=$this->validateBook($request);
  $title=DB::transaction(function() use($data,$request){
   // Next barcode from highest existing BC#### suffix + 1 (count-based collided with seeded barcodes).
   $maxBc=1000; foreach(Title::withTrashed()->pluck('barcode') as $b) if($b && preg_match('/^BC(\d+)$/',$b,$m)) $maxBc=max($maxBc,(int)$m[1]);
   $barcode=$data['barcode'] ?: 'BC'.str_pad((string)($maxBc+1),4,'0',STR_PAD_LEFT);
   $codeSeq=$maxBc+1;
   foreach(Title::withTrashed()->pluck('code') as $c) if($c && preg_match('/-(\d+)-\d+$/',$c,$m)) $codeSeq=max($codeSeq,(int)$m[1]+1);
   do {
     $code='BK-'.now()->format('Ymd').'-'.str_pad((string)$codeSeq,5,'0',STR_PAD_LEFT).'-1';
     $codeSeq++;
   } while(Title::withTrashed()->where('code',$code)->exists());
   $coverPath=$request->hasFile('cover_image') ? $request->file('cover_image')->store('covers','local') : null;
   $t=Title::create(collect($data)->except(['copies','custom','cover_image'])->all()+[
     'barcode'=>$barcode,'code'=>$code,'cover_image'=>$coverPath,
     'internal_only'=>$request->boolean('internal_only'),'status'=>$data['status']??'available']);
   $copySeq=0;
   for($i=1;$i<=$data['copies'];$i++)
     Copy::create(['title_id'=>$t->id,'barcode'=>$this->nextCopyBarcode($barcode,$copySeq),'status'=>'available','shelf'=>$data['shelf']??null]);
   $this->saveCustom($t,$data);
   $this->ensureAuthority('author',$data['author'],$data['author_en']??null);
   if(!empty($data['publisher'])) $this->ensureAuthority('publisher',$data['publisher']);
   AuditLog::record('book.created',$t,['title'=>$t->title,'copies'=>$data['copies']]);
   return $t;
  });
  return redirect()->route('books.index')->with('success','حُفظ الكتاب «'.$title->title.'» وأُنشئت نسخه بباركودات مشتقة، وأُنشئ سجل استناد لمؤلفه (قيد المراجعة).');
 }
 public function update(Request $request, Title $title){
  $this->staff(); $data=$this->validateBook($request,$title);
  $occupied=$title->copies()->whereNotIn('status',['available','processing'])->count();
  if($data['copies']<$occupied) return back()->withInput()->withErrors(['copies'=>'عدد النسخ لا يقل عن النسخ المشغولة حاليًا ('.$occupied.').']);
  DB::transaction(function() use($data,$request,$title){
   $payload=collect($data)->except(['copies','custom','cover_image'])->all();
   if(empty($payload['barcode'])) $payload['barcode']=$title->barcode ?: ('BC'.str_pad((string)($title->id+1000),4,'0',STR_PAD_LEFT));
   if($request->boolean('remove_cover') && $title->cover_image){
     Storage::disk('local')->delete($title->cover_image);
     $payload['cover_image']=null;
   }
   if($request->hasFile('cover_image')){
     if($title->cover_image) Storage::disk('local')->delete($title->cover_image);
     $payload['cover_image']=$request->file('cover_image')->store('covers','local');
   }
   $title->update($payload+['internal_only'=>$request->boolean('internal_only')]);
   $current=$title->copies()->count(); $barcode=$title->barcode;
   if($data['copies']>$current){
     $max=0;
     $existingBcs=$title->copies()->withTrashed()->pluck('barcode')->merge(RetiredBarcode::where('barcode','like',$barcode.'-%')->pluck('barcode'));
     foreach($existingBcs as $b){ if(preg_match('/-(\d+)$/',$b,$m)) $max=max($max,(int)$m[1]); }
     for($i=$current;$i<$data['copies'];$i++)
       Copy::create(['title_id'=>$title->id,'barcode'=>$this->nextCopyBarcode($barcode,$max),'status'=>'available','shelf'=>$data['shelf']??null]);
   } elseif($data['copies']<$current){
     $remove=$title->copies()->where('status','available')->latest('id')->take($current-$data['copies'])->get();
     foreach($remove as $c) $c->delete();
   }
   $title->copies()->update(['shelf'=>$data['shelf']??null]);
   $this->saveCustom($title,$data);
   AuditLog::record('book.updated',$title,['title'=>$title->title]);
  });
  return redirect()->route('books.index')->with('success','حُفظت تعديلات الكتاب.');
 }
 public function show(Title $title){
  $this->viewer();
  $title->load(['category','copies.activeLoan.user','customValues.field']);
  return view('books.show',['title'=>$title,'staff'=>auth()->user()->isStaff()||auth()->user()->hasPermission('books.manage')]);
 }
 public function destroy(Title $title){
  $this->staff();
  if($title->copies()->whereIn('status',['loaned','reserved'])->exists())
    return back()->withErrors(['book'=>'لا يُحذف عنوان له نسخ معارة أو محجوزة.']);
  AuditLog::record('book.deleted',$title,['title'=>$title->title]);
  $title->copies()->delete(); $title->delete();
  return redirect()->route('books.index')->with('success','حُذف الكتاب حذفًا ناعمًا (قابل للاسترجاع من قاعدة البيانات).');
 }
 private function labelConfig(): array {
  return [
    'width'=>max(30,(int)Setting::get('label_width_mm',60)),
    'height'=>max(20,(int)Setting::get('label_height_mm',32)),
    'per_row'=>max(1,(int)Setting::get('labels_per_row',3)),
    'per_page'=>max(1,(int)Setting::get('labels_per_page',24)),
  ];
 }
 public function printCard(Title $title){ $this->viewer();
  return view('books.card',['title'=>$title->load('category','copies'),'labelCfg'=>$this->labelConfig()]); }
 public function printLabels(Request $request){
  $this->viewer();
  $rawIds=$request->input('ids');
  $ids=array_values(array_unique(array_filter(array_map('intval',is_array($rawIds)?$rawIds:explode(',',(string)$rawIds)))));
  $titles=$ids ? Title::with(['category','copies'])->whereIn('id',$ids)->get() : collect();
  $copiesCount=$titles->sum(fn($t)=>$t->copies->count());
  return view('books.labels',['titles'=>$titles,'copiesCount'=>$copiesCount,'labelCfg'=>$this->labelConfig()]);
 }
 public function cover(Title $title){
  abort_unless($title->cover_image && Storage::disk('local')->exists($title->cover_image),404);
  return response()->file(Storage::disk('local')->path($title->cover_image));
 }
 // Book custom fields builder (Super Admin only)
 public function fields(){ $this->superOnly(); return view('books.fields',['fields'=>CustomField::where('user_type','book')->orderBy('sort_order')->get()]); }
 public function storeField(Request $request){
  $this->superOnly();
  $data=$request->validate(['label'=>['required','string','max:100'],'type'=>['required',Rule::in(['text','number','date','select'])],
    'options'=>['nullable','string'],'required'=>['nullable','boolean']]);
  if(CustomField::where('user_type','book')->where('label',$data['label'])->exists())
    return back()->withErrors(['label'=>'يوجد حقل بهذا الاسم.']);
  $options=($data['options']??null)?array_values(array_filter(array_map('trim',explode(',',$data['options'])))):null;
  if($data['type']==='select'&&!$options) return back()->withErrors(['options'=>'حقل القائمة يحتاج خيارات مفصولة بفاصلة.']);
  $n=CustomField::withTrashed()->where('user_type','book')->count()+1;
  do {
    $key='book_'.$n.'_'.substr(md5($data['label']),0,6);
    $n++;
  } while(CustomField::withTrashed()->where('user_type','book')->where('key',$key)->exists());
  $f=CustomField::create(['user_type'=>'book','label'=>$data['label'],'key'=>$key,'type'=>$data['type'],'options'=>$options,
    'required'=>$request->boolean('required'),'active'=>true]);
  AuditLog::record('custom_field.created',$f,['entity'=>'book']);
  return back()->with('success','أُضيف الحقل المخصص وظهر في نموذج الكتاب وجدوله وتفاصيله.');
 }
 public function destroyField(CustomField $field){ $this->superOnly(); abort_unless($field->user_type==='book',404);
  $field->update(['active'=>false]); $field->delete(); return back()->with('success','عُطّل الحقل المخصص.'); }
}
