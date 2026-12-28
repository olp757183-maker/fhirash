<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Ebook,EbookSection,Title};
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\{Rule,ValidationException};
class DigitalLibraryController extends Controller {
 private function staff(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('digital.manage'),403); }
 private function visibleSections(){ return EbookSection::orderBy('sort_order')->orderBy('id')
   ->when(!auth()->user()->isSuperAdmin(),fn($q)=>$q->where('hidden',false))->get(); }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('digital-library'),403);
  $tab=$request->get('tab','public'); $sections=$this->visibleSections();
  $term=trim((string)$request->q);
  $ebooks=Ebook::with(['section','adder'])
    ->when(!auth()->user()->isSuperAdmin(),fn($q)=>$q->where(fn($w)=>$w->whereNull('section_id')->orWhereHas('section',fn($s)=>$s->where('hidden',false))))
    ->when($request->section_id,fn($q)=>$q->where('section_id',$request->section_id))
    ->when($term!=='',fn($q)=>$q->where(function($w) use($term){
      Search::whereLike($w,'title',$term);
      Search::orWhereLike($w,'author',$term);
    }))
    ->latest()->get();
  $paper=collect();
  if($tab==='all'&&$term!==''){
    $paper=Title::with('category')->withCount(['copies','copies as available_count'=>fn($q)=>$q->where('status','available')])
      ->search($term)->get();
  }
  return view('digital.index',['tab'=>$tab,'sections'=>$sections,'allSections'=>$sections,
    'ebooks'=>$ebooks,'paper'=>$paper,'staff'=>auth()->user()->isStaff()||auth()->user()->hasPermission('digital.manage')]);
 }
 public function store(Request $request){ $this->staff();
  $d=$request->validate(['title'=>['required','string','max:255'],'author'=>['required','string','max:255'],
   'section_id'=>['nullable','exists:ebook_sections,id'],'access_mode'=>['required',Rule::in(array_keys(Ebook::ACCESS))],
   'pages'=>['nullable','integer','min:1'],'file'=>['required','file','mimes:pdf','max:51200']]);
  if(!empty($d['section_id'])){
    $sec=EbookSection::findOrFail($d['section_id']);
    if($sec->hidden) abort_unless(auth()->user()->isSuperAdmin(),403);
  }
  $file=$request->file('file');
  $header=@file_get_contents($file->getRealPath(),false,null,0,5);
  if($header!=='%PDF-') throw ValidationException::withMessages(['file'=>'الملف المرفوع ليس ملف PDF صالحًا (ترويسة %PDF- مفقودة).']);
  $path=$file->store('ebooks','local');
  $e=Ebook::create(['title'=>$d['title'],'author'=>$d['author'],'section_id'=>$d['section_id']??null,
    'access_mode'=>$d['access_mode'],'pages'=>$d['pages']??null,'file_path'=>$path,
    'original_name'=>$file->getClientOriginalName(),'added_by'=>auth()->id()]);
  AuditLog::record('ebook.uploaded',$e,['title'=>$e->title]);
  return back()->with('success','رُفع الكتاب PDF إلى المكتبة الإلكترونية.');
 }
 private function guardEbook(Ebook $ebook){ abort_unless(auth()->user()->hasModule('digital-library'),403);
  if($ebook->section?->hidden) abort_unless(auth()->user()->isSuperAdmin(),403); }
 public function read(Ebook $ebook){ $this->guardEbook($ebook);
  abort_unless($ebook->canRead(),403,'وضع الوصول لهذا الكتاب: تنزيل فقط.');
  if($ebook->file_path&&Storage::disk('local')->exists($ebook->file_path))
    return response()->file(Storage::disk('local')->path($ebook->file_path),['Content-Type'=>'application/pdf']);
  return view('digital.reader',['ebook'=>$ebook]);
 }
 public function download(Ebook $ebook){ $this->guardEbook($ebook);
  abort_unless($ebook->canDownload(),403,'وضع الوصول لهذا الكتاب: قراءة فقط.');
  abort_unless($ebook->file_path&&Storage::disk('local')->exists($ebook->file_path),404,'لا ملف مرفوع لهذا الكتاب التجريبي بعد.');
  $downloadName=str_replace(['/','\\','"'],'-',$ebook->original_name?:$ebook->title.'.pdf');
  return Storage::disk('local')->download($ebook->file_path,$downloadName);
 }
 public function destroy(Ebook $ebook){ $this->staff();
  if($ebook->file_path) Storage::disk('local')->delete($ebook->file_path);
  AuditLog::record('ebook.deleted',$ebook,['title'=>$ebook->title]);
  $ebook->delete(); return back()->with('success','حُذف الكتاب الإلكتروني.');
 }
 // Customize sections: Super Admin only (prototype)
 public function customize(){ abort_unless(auth()->user()->isSuperAdmin(),403);
  return view('digital.customize',['sections'=>EbookSection::orderBy('sort_order')->orderBy('id')->get()]); }
 public function storeSection(Request $request){ abort_unless(auth()->user()->isSuperAdmin(),403);
  $d=$request->validate(['name'=>['required','string','max:255']]);
  $sec=EbookSection::create(['name'=>$d['name'],'sort_order'=>EbookSection::max('sort_order')+1]);
  AuditLog::record('ebook_section.created',$sec,['name'=>$sec->name]);
  return back()->with('success','أُضيف القسم الموضوعي.');
 }
 public function updateSection(Request $request, EbookSection $section){ abort_unless(auth()->user()->isSuperAdmin(),403);
  $d=$request->validate(['name'=>['required','string','max:255'],'hidden'=>['nullable','boolean']]);
  $section->update(['name'=>$d['name'],'hidden'=>$request->boolean('hidden')]);
  AuditLog::record('ebook_section.updated',$section,['name'=>$section->name,'hidden'=>$section->hidden]);
  return back()->with('success','حُفظ القسم.');
 }
 public function moveSection(Request $request, EbookSection $section){ abort_unless(auth()->user()->isSuperAdmin(),403);
  $dir=$request->validate(['dir'=>['required',Rule::in(['up','down'])]])['dir'];
  $ordered=EbookSection::orderBy('sort_order')->orderBy('id')->get()->values();
  foreach($ordered as $idx=>$sec) if($sec->sort_order!==$idx) $sec->update(['sort_order'=>$idx]);
  $pos=$ordered->search(fn($s)=>$s->id===$section->id);
  $swapIdx=$pos!==false ? ($dir==='up'?$pos-1:$pos+1) : -1;
  if($swapIdx>=0 && $swapIdx<$ordered->count()){
    $other=$ordered[$swapIdx];
    [$a,$b]=[$ordered[$pos]->sort_order,$other->sort_order];
    $ordered[$pos]->update(['sort_order'=>$b]); $other->update(['sort_order'=>$a]);
  }
  AuditLog::record('ebook_section.moved',$section,['dir'=>$dir]);
  return back()->with('success','حُدّث ترتيب الأقسام.');
 }
}
