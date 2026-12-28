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
 public function category(){ return $this->belongsTo(Category::class); }
 public function customValues(){ return $this->hasMany(TitleCustomValue::class); }
 public function scopeSearch($q, ?string $term){
   $term=\App\Support\Digits::normalize($term);
   if($term==='') return $q;
   $like="%{$term}%";
   $cleanIsbn=\App\Support\Isbn::clean($term);
   $normIsbn=\App\Support\Isbn::tryNormalize($term);
   return $q->where(function($w) use($like,$cleanIsbn,$normIsbn){
     $w->where('title','like',$like)
       ->orWhere('title_en','like',$like)
       ->orWhere('author','like',$like)
       ->orWhere('author_en','like',$like)
       ->orWhere('isbn','like',$like)
       ->when($cleanIsbn!=='',fn($q)=>$q->orWhere('isbn','like',"%{$cleanIsbn}%"))
       ->when($normIsbn!==null,fn($q)=>$q->orWhere('isbn',$normIsbn))
       ->orWhere('code','like',$like)
       ->orWhere('barcode','like',$like)
       ->orWhere('publisher','like',$like)
       ->orWhere('dewey_code','like',$like)
       ->orWhere('shelf','like',$like)
       ->orWhere('publish_year','like',$like)
       ->orWhere('acq_source','like',$like)
       ->orWhere('acq_from','like',$like)
       ->orWhereHas('category',fn($c)=>$c->where('name_ar','like',$like)->orWhere('name_en','like',$like)->orWhere('dewey','like',$like))
       ->orWhereHas('copies',fn($c)=>$c->where('barcode','like',$like)->orWhere('shelf','like',$like))
       ->orWhereHas('customValues',fn($cv)=>$cv->where('value','like',$like)->whereHas('field',fn($f)=>$f->where('active',true)));
   });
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
