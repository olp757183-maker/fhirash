<?php
namespace App\Http\Controllers;
use App\Models\{Due,Title,User};
use App\Services\DuesService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
class DuesScreenController extends Controller {
 private function manager(){ abort_unless(auth()->user()->isStaff()||auth()->user()->hasPermission('dues.manage'),403); }
 public function index(Request $request){
  abort_unless(auth()->user()->hasModule('dues'),403);
  $dues=Due::with(['user','title','creator','settler'])
    ->when($request->status,fn($q)=>$q->where('status',$request->status))
    ->when($request->type,fn($q)=>$q->where('type',$request->type))
    ->latest()->paginate(50)->withQueryString();
  $cards=['open'=>(int)Due::where('status','open')->sum('amount'),
    'settled'=>(int)Due::where('status','settled')->sum('amount'),
    'waived'=>(int)Due::where('status','waived')->sum('amount'),
    'repair'=>(int)Due::where('status','repair')->sum('amount')];
  return view('dues.index',['dues'=>$dues,'cards'=>$cards,
    'members'=>User::whereNotIn('user_type',['super_admin','librarian'])->orderBy('name')->get(),
    'titles'=>Title::orderBy('title')->get(),
    'staff'=>auth()->user()->isStaff()||auth()->user()->hasPermission('dues.manage')]);
 }
 public function store(Request $request, DuesService $dues){ $this->manager();
  $d=$request->validate(['user_id'=>['required','exists:users,id'],'title_id'=>['nullable','exists:titles,id'],
    'type'=>['required',Rule::in(['late','damage','lost','manual'])],'amount'=>['required','integer','min:1'],
    'reason'=>['nullable','string','max:500']]);
  $dues->recordTyped(auth()->user(),User::findOrFail($d['user_id']),$d['title_id']??null,$d['type'],(int)$d['amount'],$d['reason']??null);
  return back()->with('success','سُجّل المستحق.');
 }
 public function settleMode(Request $request, Due $due, DuesService $dues){ $this->manager();
  $d=$request->validate(['mode'=>['required',Rule::in(['collect','waive','repair'])]]);
  $dues->settle(auth()->user(),$due,$d['mode']);
  return back()->with('success','سُوّي المستحق ووثّق بالاسم والتاريخ.');
 }
}
