<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,Category};
use Illuminate\Http\Request;
class CategoryController extends Controller {
 private function staff(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('categories.manage'),403); }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('categories'),403);
  $term=trim((string)$request->q);
  $cats=Category::withCount('titles')->when($term!=='',fn($q)=>$q->where(function($w) use($term){
    \App\Support\Search::whereLike($w,'name_ar',$term);
    \App\Support\Search::orWhereLike($w,'name_en',$term);
    \App\Support\Search::orWhereLike($w,'dewey',$term);
  }))->orderBy('dewey')->get();
  foreach($cats as $c) $c->copies_count=$c->copiesCount();
  return view('categories.index',['categories'=>$cats,'staff'=>auth()->user()->isStaff()||auth()->user()->hasPermission('categories.manage')]);
 }
 public function store(Request $request){ $this->staff();
  $d=$request->validate(['name_ar'=>['required','string','max:255'],'name_en'=>['nullable','string','max:255'],
   'dewey'=>['nullable','string','max:20'],'icon'=>['nullable','string','max:16'],'description'=>['nullable','string']]);
  $d['name_en']=($d['name_en']??null)?:$d['name_ar']; $d['icon']=($d['icon']??null)?:'📚';
  $c=Category::create($d); AuditLog::record('category.created',$c);
  return back()->with('success','أُضيفت الكلية / القسم في المكتبة المركزية.');
 }
 public function update(Request $request, Category $category){ $this->staff();
  $d=$request->validate(['name_ar'=>['required','string','max:255'],'name_en'=>['nullable','string','max:255'],
   'dewey'=>['nullable','string','max:20'],'icon'=>['nullable','string','max:16'],'description'=>['nullable','string']]);
  $category->update($d); AuditLog::record('category.updated',$category);
  return back()->with('success','حُفظت تعديلات الكلية / القسم.');
 }
 public function destroy(Category $category){ $this->staff();
  AuditLog::record('category.deleted',$category,['name'=>$category->name_ar,'titles'=>$category->titles()->count()]);
  $category->titles()->update(['category_id'=>null]); $category->delete();
  return back()->with('success','حُذفت الكلية / القسم؛ الكتب المرتبطة لم تُحذف وتحتاج إعادة تصنيف.');
 }
}
