<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Title extends Model {
 use SoftDeletes;
 public const STATUSES=['available'=>'متاح','loaned'=>'معار','reserved'=>'محجوز','damaged'=>'تالف','lost'=>'مفقود'];
 protected $fillable=['title','author','code','title_en','author_en','isbn','barcode','category_id','shelf','dewey_code','publish_year','publisher','purchase_price','replacement_price','status','internal_only','acq_source','acq_from','cover_image'];
 protected function casts(): array { return ['internal_only'=>'boolean']; }
 public function copies(){ return $this->hasMany(Copy::class); }
 public function availableCopies(){ return $this->copies()->where('status','available'); }
 public function loans(){ return $this->hasMany(Loan::class); }
 public function loanRequests(){ return $this->hasMany(LoanRequest::class); }
 public function category(){ return $this->belongsTo(Category::class); }
 public function customValues(){ return $this->hasMany(TitleCustomValue::class); }
 public function scopeSearch($q, ?string $term){
   $term=\App\Support\Digits::normalize($term);
   if($term==='') return $q;
   $cleanIsbn=\App\Support\Isbn::clean($term);
   $normIsbn=\App\Support\Isbn::tryNormalize($term);
   return $q->where(function($w) use($term,$cleanIsbn,$normIsbn){
     \App\Support\Search::whereLike($w,'title',$term);
     \App\Support\Search::orWhereLike($w,'title_en',$term);
     \App\Support\Search::orWhereLike($w,'author',$term);
     \App\Support\Search::orWhereLike($w,'author_en',$term);
     \App\Support\Search::orWhereLike($w,'isbn',$term);
     $w->when($cleanIsbn!=='',fn($q)=>\App\Support\Search::orWhereLike($q,'isbn',$cleanIsbn))
       ->when($normIsbn!==null,fn($q)=>$q->orWhere('isbn',$normIsbn));
     \App\Support\Search::orWhereLike($w,'code',$term);
     \App\Support\Search::orWhereLike($w,'barcode',$term);
     \App\Support\Search::orWhereLike($w,'publisher',$term);
     \App\Support\Search::orWhereLike($w,'dewey_code',$term);
     \App\Support\Search::orWhereLike($w,'shelf',$term);
     \App\Support\Search::orWhereLike($w,'publish_year',$term);
     \App\Support\Search::orWhereLike($w,'acq_source',$term);
     \App\Support\Search::orWhereLike($w,'acq_from',$term);
     $w->orWhereHas('category',function($c) use($term){
         \App\Support\Search::whereLike($c,'name_ar',$term);
         \App\Support\Search::orWhereLike($c,'name_en',$term);
         \App\Support\Search::orWhereLike($c,'dewey',$term);
       })
       ->orWhereHas('copies',function($c) use($term){
         \App\Support\Search::whereLike($c,'barcode',$term);
         \App\Support\Search::orWhereLike($c,'shelf',$term);
       })
       ->orWhereHas('customValues',function($cv) use($term){
         \App\Support\Search::whereLike($cv,'value',$term);
         $cv->whereHas('field',fn($f)=>$f->where('active',true));
       });
   });
 }
 public function scopeWhereDerivedStatus($q, string $status){
   if(!array_key_exists($status,self::STATUSES)) return $q;
   $precedence=['available','reserved','loaned','damaged','lost'];
   $idx=array_search($status,$precedence,true);
   $higher=array_slice($precedence,0,$idx);
   return $q->where(function($w) use($status,$precedence,$higher){
     $w->where(function($derived) use($status,$higher){
       if($higher!==[]) $derived->whereDoesntHave('copies',fn($c)=>$c->whereIn('status',$higher));
       $derived->whereHas('copies',fn($c)=>$c->where('status',$status));
     })->orWhere(function($fallback) use($status,$precedence){
       $fallback->whereDoesntHave('copies',fn($c)=>$c->whereIn('status',$precedence))
         ->where('status',$status);
     });
   });
 }
 public function deleteBlockReasons(): array {
   $reasons=[];
   $activeLoans=$this->loans()->active()->count();
   if($activeLoans>0) $reasons[]="إعارة نشطة ({$activeLoans})";
   $loanedCopies=$this->copies()->where('status','loaned')->count();
   if($loanedCopies>0 && $activeLoans===0) $reasons[]="نسخ بحالة معارة ({$loanedCopies})";
   $reservedCopies=$this->copies()->where('status','reserved')->count();
   if($reservedCopies>0) $reasons[]="نسخ محجوزة ({$reservedCopies})";
   $openRequests=$this->loanRequests()->open()->count();
   if($openRequests>0) $reasons[]="طلبات استعارة مفتوحة ({$openRequests})";
   return $reasons;
 }
 public function statusLabel(): string {
   // Derived from copies when copies exist (honest live status), else stored.
   $avail=$this->copies()->where('status','available')->count();
   if($avail>0) return 'متاح';
   $st=$this->copies()->pluck('status');
   if($st->contains('reserved')) return 'محجوز';
   if($st->contains('loaned')) return 'معار';
   if($st->contains('damaged')) return 'تالف';
   if($st->contains('lost')) return 'مفقود';
   return self::STATUSES[$this->status]??$this->status;
 }
}
