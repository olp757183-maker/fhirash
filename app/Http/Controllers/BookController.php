<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Authority,Category,Copy,CustomField,Loan,OptionItem,RetiredBarcode,Setting,Title,TitleCustomValue};
use App\Support\{Csv,Digits,Isbn,Search};
use Illuminate\Database\UniqueConstraintViolationException;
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
   ->when($request->status,fn($q)=>$q->whereDerivedStatus($request->status))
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
  if($request->has('barcode')){
    $normBc=Digits::normalize($request->input('barcode'));
    $request->merge(['barcode'=>$normBc===''?null:$normBc]);
  }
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
  $barcode=trim((string)($validated['barcode']??''));
  if($barcode!==''){
    if(!preg_match('/^[\x20-\x7E]+$/',$barcode)){
      throw ValidationException::withMessages(['barcode'=>'الباركود يقبل أحرفًا إنجليزية وأرقامًا ورموز ASCII القابلة للطباعة والمسح فقط (مثال: BC1001).']);
    }
    $low=mb_strtolower($barcode);
    $titleDup=Title::withTrashed()->whereRaw('LOWER(barcode) = ?',[$low])->when($title,fn($q)=>$q->where('id','!=',$title->id))->exists();
    $codeDup=Title::withTrashed()->whereRaw('LOWER(code) = ?',[$low])->exists();
    $copyDup=Copy::withTrashed()->whereRaw('LOWER(barcode) = ?',[$low])->exists();
    $retDup=RetiredBarcode::whereRaw('LOWER(barcode) = ?',[$low])->exists();
    if($titleDup||$codeDup||$copyDup||$retDup){
      throw ValidationException::withMessages(['barcode'=>"الباركود «{$barcode}» مستخدم أو متقاعد بالفعل (في عنوان أو كود أو نسخة)؛ اختر باركودًا مختلفًا."]);
    }
    $validated['barcode']=$barcode;
  } else {
    $validated['barcode']=null;
  }
  try {
    $normalized=Isbn::normalize($validated['isbn']??null);
  } catch(\InvalidArgumentException $e){
    throw ValidationException::withMessages(['isbn'=>$e->getMessage()]);
  }
  if($normalized!==null){
    $dup=Title::withTrashed()->whereNotNull('isbn')->where('isbn','!=','')
      ->when($title,fn($q)=>$q->where('id','!=',$title->id))
      ->get()
      ->first(fn($t)=>$t->isbn===$normalized || Isbn::tryNormalize($t->isbn)===$normalized);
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
  do {
    $seq++;
    $bc=$prefix.'-'.str_pad((string)$seq,2,'0',STR_PAD_LEFT);
    $low=mb_strtolower($bc);
  } while(
    Copy::withTrashed()->whereRaw('LOWER(barcode) = ?',[$low])->exists()
    || RetiredBarcode::whereRaw('LOWER(barcode) = ?',[$low])->exists()
    || Title::withTrashed()->whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low])->exists()
  );
  return $bc;
 }
 private function ensureAuthority(string $type, string $name, ?string $nameEn=null): void {
  $existing=Authority::withTrashed()->where('type',$type)->where('name',$name)->first();
  if($existing){ if($existing->trashed()) $existing->restore(); return; }
  Authority::create(['type'=>$type,'name'=>$name,'name_en'=>$nameEn,'status'=>'pending']);
 }
 public function store(Request $request){
  $this->staff(); $data=$this->validateBook($request);
  $uploadedCover=null;
  try {
   if($request->hasFile('cover_image')){
     $uploadedCover=$request->file('cover_image')->store('covers','local');
   }
   $title=DB::transaction(function() use($data,$request,$uploadedCover){
    // Next barcode from highest existing BC#### suffix + 1 (skipping collisions).
    $maxBc=1000; foreach(Title::withTrashed()->pluck('barcode') as $b) if($b && preg_match('/^BC(\d+)$/i',$b,$m)) $maxBc=max($maxBc,(int)$m[1]);
    $barcode=trim((string)($data['barcode']??''));
    if($barcode===''){
      $seq=$maxBc;
      do {
        $seq++;
        $barcode='BC'.str_pad((string)$seq,4,'0',STR_PAD_LEFT);
        $low=mb_strtolower($barcode);
      } while(
        Title::withTrashed()->whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low])->exists()
        || Copy::withTrashed()->whereRaw('LOWER(barcode) = ?',[$low])->exists()
        || RetiredBarcode::whereRaw('LOWER(barcode) = ?',[$low])->exists()
      );
    }
    $codeSeq=$maxBc+1;
    foreach(Title::withTrashed()->pluck('code') as $c) if($c && preg_match('/-(\d+)-\d+$/',$c,$m)) $codeSeq=max($codeSeq,(int)$m[1]+1);
    do {
      $code='BK-'.now()->format('Ymd').'-'.str_pad((string)$codeSeq,5,'0',STR_PAD_LEFT).'-1';
      $codeSeq++;
    } while(Title::withTrashed()->where('code',$code)->exists());
    $t=Title::create(collect($data)->except(['copies','custom','cover_image'])->all()+[
      'barcode'=>$barcode,'code'=>$code,'cover_image'=>$uploadedCover,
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
  } catch(UniqueConstraintViolationException $e){
   if($uploadedCover) Storage::disk('local')->delete($uploadedCover);
   throw ValidationException::withMessages(['isbn'=>'الباركود أو رقم ISBN مسجّل بالفعل في قاعدة البيانات.']);
  } catch(\Throwable $e){
   if($uploadedCover) Storage::disk('local')->delete($uploadedCover);
   throw $e;
  }
  return redirect()->route('books.index')->with('success','حُفظ الكتاب «'.$title->title.'» وأُنشئت نسخه بباركودات مشتقة، وأُنشئ سجل استناد لمؤلفه (قيد المراجعة).');
 }
 public function update(Request $request, Title $title){
  $this->staff(); $data=$this->validateBook($request,$title);
  $currentCopies=$title->copies()->orderByDesc('id')->get();
  $deletableCopies=$currentCopies->filter(fn(Copy $c)=>$c->status==='available' && !$c->hasHistory())->values();
  $minCopies=$currentCopies->count()-$deletableCopies->count();
  if($data['copies']<$minCopies){
    return back()->withInput()->withErrors(['copies'=>"عدد النسخ لا يقل عن النسخ المشغولة أو ذات السجل التاريخي ({$minCopies})."]);
  }
  $newCoverPath=null;
  $oldCoverToDelete=null;
  try {
   if($request->hasFile('cover_image')){
     $newCoverPath=$request->file('cover_image')->store('covers','local');
     $oldCoverToDelete=$title->cover_image;
   } elseif($request->boolean('remove_cover') && $title->cover_image){
     $oldCoverToDelete=$title->cover_image;
   }
   DB::transaction(function() use($data,$request,$title,$currentCopies,$deletableCopies,$newCoverPath){
    $payload=collect($data)->except(['copies','custom','cover_image'])->all();
    if(empty($payload['barcode'])) $payload['barcode']=$title->barcode ?: ('BC'.str_pad((string)($title->id+1000),4,'0',STR_PAD_LEFT));
    if($newCoverPath!==null){
      $payload['cover_image']=$newCoverPath;
    } elseif($request->boolean('remove_cover')){
      $payload['cover_image']=null;
    }
    $title->update($payload+['internal_only'=>$request->boolean('internal_only')]);
    $current=$currentCopies->count(); $barcode=$title->barcode;
    if($data['copies']>$current){
      $max=0;
      $escPrefix=Search::escapeLike($barcode);
      $existingBcs=$title->copies()->withTrashed()->pluck('barcode')->merge(
        RetiredBarcode::whereRaw(Search::likeSql('barcode'),[$escPrefix.'-%'])->pluck('barcode')
      );
      foreach($existingBcs as $b){ if(preg_match('/-(\d+)$/',$b,$m)) $max=max($max,(int)$m[1]); }
      for($i=$current;$i<$data['copies'];$i++)
        Copy::create(['title_id'=>$title->id,'barcode'=>$this->nextCopyBarcode($barcode,$max),'status'=>'available','shelf'=>$data['shelf']??null]);
    } elseif($data['copies']<$current){
      foreach($deletableCopies->take($current-$data['copies']) as $c) $c->delete();
    }
    $title->copies()->update(['shelf'=>$data['shelf']??null]);
    $this->saveCustom($title,$data);
    AuditLog::record('book.updated',$title,['title'=>$title->title]);
   });
  } catch(UniqueConstraintViolationException $e){
   if($newCoverPath) Storage::disk('local')->delete($newCoverPath);
   throw ValidationException::withMessages(['isbn'=>'الباركود أو رقم ISBN مسجّل بالفعل في قاعدة البيانات.']);
  } catch(\Throwable $e){
   if($newCoverPath) Storage::disk('local')->delete($newCoverPath);
   throw $e;
  }
  if($oldCoverToDelete && $oldCoverToDelete!==$newCoverPath){
    Storage::disk('local')->delete($oldCoverToDelete);
  }
  return redirect()->route('books.index')->with('success','حُفظت تعديلات الكتاب.');
 }
 public function show(Title $title){
  $this->viewer();
  $title->load(['category','copies.activeLoan.user','customValues.field']);
  $u=auth()->user();
  $canSeeBorrower=$u->isStaff() || $u->hasPermission('loans.manage');
  return view('books.show',['title'=>$title,'staff'=>$u->isStaff()||$u->hasPermission('books.manage'),'canSeeBorrower'=>$canSeeBorrower]);
 }
 private function retireAndDeleteTitle(Title $title): void {
  DB::transaction(function() use($title){
   AuditLog::record('book.deleted',$title,['title'=>$title->title,'code'=>$title->code]);
   foreach($title->copies()->get() as $copy){
     $copy->delete();
   }
   $title->delete();
  });
 }
 public function destroy(Title $title){
  $this->staff();
  $reasons=$title->deleteBlockReasons();
  if($reasons!==[]){
    return back()->withErrors(['book'=>'لا يُحذف عنوان «'.$title->title.'»: '.implode('، ',$reasons).'.']);
  }
  $this->retireAndDeleteTitle($title);
  return redirect()->route('books.index')->with('success','حُذف الكتاب حذفًا ناعمًا (قابل للاسترجاع من قاعدة البيانات).');
 }
 private function parseBulkIds(Request $request, int $max=100): array {
  $rawIds=$request->input('ids');
  $ids=array_values(array_unique(array_filter(array_map('intval',is_array($rawIds)?$rawIds:explode(',',(string)$rawIds)),fn($v)=>$v>0)));
  if(count($ids)>$max){
    throw ValidationException::withMessages(['ids'=>"الحد الأقصى للإجراء الجماعي هو {$max} عنوانًا في المرة الواحدة."]);
  }
  return $ids;
 }
 public function bulkExport(Request $request){
  $this->viewer();
  $ids=$this->parseBulkIds($request, 200);
  if($ids===[]) return back()->withErrors(['ids'=>'حدد عنوانًا واحدًا على الأقل للتصدير.']);
  $titles=Title::with('category')->withCount(['copies','copies as available_count'=>fn($q)=>$q->where('status','available')])
    ->whereIn('id',$ids)->orderBy('id')->get();
  if($titles->count()!==count($ids)){
    throw ValidationException::withMessages(['ids'=>'بعض العناوين المحددة غير موجودة.']);
  }
  $headers=['الكود','العنوان','المؤلف','الكلية / القسم','ISBN','الباركود','الرف','النسخ','المتاح','الحالة','سعر الاستبدال'];
  $csv="\xEF\xBB\xBF".Csv::encodeRow($headers);
  foreach($titles as $t){
    $csv.=Csv::encodeRow([$t->code,$t->title,$t->author,$t->category?->name_ar,$t->isbn,$t->barcode,$t->shelf,
      $t->copies_count,$t->available_count,$t->statusLabel(),$t->replacement_price]);
  }
  AuditLog::record('books.exported',null,['count'=>$titles->count(),'ids'=>$ids]);
  return response($csv,200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="fihristak-books-selected.csv"']);
 }
 public function confirmBulkDelete(Request $request){
  $this->staff();
  $ids=$this->parseBulkIds($request);
  $titles=$ids ? Title::with('category')->withCount('copies')->whereIn('id',$ids)->orderBy('id')->get() : collect();
  if($ids && $titles->count()!==count($ids)){
    throw ValidationException::withMessages(['ids'=>'بعض العناوين المحددة غير موجودة.']);
  }
  $rows=$titles->map(function(Title $t){
    $reasons=$t->deleteBlockReasons();
    return ['title'=>$t,'blocked'=>$reasons!==[],'reasons'=>$reasons];
  });
  return view('books.bulk-delete',['rows'=>$rows,'ids'=>$ids]);
 }
 public function bulkDestroy(Request $request){
  $this->staff();
  if(!$request->boolean('confirmed')){
    return redirect()->route('books.bulk_delete.confirm',['ids'=>implode(',',$this->parseBulkIds($request))])
      ->withErrors(['confirmed'=>'يجب تأكيد الحذف الجماعي من شاشة التأكيد أولًا.']);
  }
  $ids=$this->parseBulkIds($request);
  if($ids===[]) return redirect()->route('books.index')->withErrors(['ids'=>'لم يُحدَّد أي عنوان للحذف.']);
  $titles=Title::whereIn('id',$ids)->get();
  if($titles->count()!==count($ids)){
    return redirect()->route('books.index')->withErrors(['ids'=>'بعض العناوين المحددة غير موجودة.']);
  }
  $deleted=0; $rejected=[];
  foreach($titles as $t){
    $reasons=$t->deleteBlockReasons();
    if($reasons!==[]){
      $rejected[]="«{$t->title}»: ".implode('، ',$reasons);
      continue;
    }
    $this->retireAndDeleteTitle($t);
    $deleted++;
  }
  $redirect=redirect()->route('books.index');
  if($deleted>0) $redirect=$redirect->with('success',"حُذف {$deleted} عنوانًا حذفًا ناعمًا مع حفظ التاريخ وتقاعد باركودات النسخ.");
  if($rejected!==[]) $redirect=$redirect->withErrors(['bulk_delete'=>'رُفض حذف العناوين التالية لارتباطها بتداول قائم: '.implode(' | ',$rejected)]);
  return $redirect;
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
  $title->load(['category','copies'=>fn($q)=>$q->whereNotIn('status',['written_off','lost'])]);
  return view('books.card',['title'=>$title,'labelCfg'=>$this->labelConfig()]); }
 public function printLabels(Request $request){
  $this->viewer();
  $ids=$this->parseBulkIds($request, 100);
  $includeUnavailable=$request->boolean('include_unavailable');
  $titles=$ids ? Title::with(['category','copies'=>function($q) use($includeUnavailable){
    if(!$includeUnavailable) $q->whereNotIn('status',['written_off','lost']);
  }])->whereIn('id',$ids)->get() : collect();
  if($ids && $titles->count()!==count($ids)){
    throw ValidationException::withMessages(['ids'=>'بعض العناوين المحددة لطباعة الملصقات غير موجودة.']);
  }
  $copiesCount=$titles->sum(fn($t)=>$t->copies->count());
  return view('books.labels',['titles'=>$titles,'copiesCount'=>$copiesCount,'labelCfg'=>$this->labelConfig()]);
 }
 public function cover(Title $title){
  $u=auth()->user();
  abort_unless($u->hasModule('books') || $u->hasPermission('catalogue.view'),403);
  if($title->internal_only){
    abort_unless($u->isStaff() || $u->hasPermission('books.manage') || $u->hasModule('books'),403);
  }
  abort_unless($title->cover_image && Storage::disk('local')->exists($title->cover_image),404);
  return response()->file(Storage::disk('local')->path($title->cover_image));
 }
 public function lookupBarcode(Request $request){
  $u=auth()->user();
  abort_unless($u->isStaff()||$u->hasPermission('loans.manage')||$u->hasPermission('shelf_audit.manage')||$u->hasPermission('accounts.register_and_lend'),403);
  $code=Digits::normalize($request->query('code'));
  if($code===''){
    return response()->json(['found'=>false,'message'=>'أدخل باركودًا أو كودًا.']);
  }
  $low=mb_strtolower($code);
  $copy=Copy::with('title')->whereRaw('LOWER(barcode) = ?',[$low])->first();
  if($copy){
    return response()->json([
      'found'=>true,'kind'=>'copy','barcode'=>$copy->barcode,
      'title'=>$copy->title?->title ?? '—',
      'copy_status'=>$copy->status,'status_label'=>$copy->statusLabel(),
      'internal_only'=>(bool)($copy->title?->internal_only),
    ]);
  }
  $title=Title::whereRaw('LOWER(barcode) = ? OR LOWER(code) = ?',[$low,$low])->first();
  if($title){
    return response()->json([
      'found'=>true,'kind'=>'title','barcode'=>$title->barcode ?? $title->code,
      'title'=>$title->title,
      'copy_status'=>null,'status_label'=>$title->statusLabel(),
      'internal_only'=>(bool)$title->internal_only,
    ]);
  }
  $loan=Loan::active()->with('title','copy')->whereRaw('LOWER(ticket_number) = ?',[$low])->first();
  if($loan){
    return response()->json([
      'found'=>true,'kind'=>'ticket','barcode'=>$loan->ticket_number,
      'title'=>$loan->title?->title ?? '—',
      'copy_status'=>$loan->copy?->status,'status_label'=>$loan->copy?->statusLabel() ?? 'نشطة',
      'internal_only'=>(bool)($loan->title?->internal_only),
    ]);
  }
  return response()->json(['found'=>false,'barcode'=>$code,'message'=>'باركود غير معروف: '.$code]);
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
  AuditLog::record('custom_field.deleted',$field,['entity'=>'book','label'=>$field->label]);
  $field->update(['active'=>false]); $field->delete(); return back()->with('success','عُطّل الحقل المخصص.'); }
}
