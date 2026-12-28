<?php
namespace Tests\Feature;
use App\Models\{Loan,LoanRequest,Title,User};
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
/** Regression: seeded tickets (up to TKT-00020) collided with count-based numbering
    on POST /catalogue/{id}/request (owner hit duplicate TKT-00015 on Windows). */
class TicketNumberRegressionTest extends TestCase {
 use RefreshDatabase;
 public function test_new_request_after_demo_seed_gets_unique_ticket_above_seeded_max(): void {
  $this->seed(DemoSeeder::class);
  $this->assertDatabaseHas('loan_requests',['ticket_number'=>'TKT-00015']);
  $member=User::factory()->create(['user_type'=>'student','academic_number'=>'ST-TKT-1']);
  $title=Title::whereHas('copies',fn($q)=>$q->where('status','available'))->firstOrFail();
  $this->actingAs($member)->post('/catalogue/'.$title->id.'/request')->assertRedirect()->assertSessionHasNoErrors();
  $req=LoanRequest::where('user_id',$member->id)->firstOrFail();
  $this->assertSame('TKT-00021',$req->ticket_number);
  // A second request and a direct loan keep climbing without collision.
  $title2=Title::where('id','!=',$title->id)->whereHas('copies',fn($q)=>$q->where('status','available'))->firstOrFail();
  $this->actingAs($member)->post('/catalogue/'.$title2->id.'/request')->assertRedirect()->assertSessionHasNoErrors();
  $this->assertSame('TKT-00022',LoanRequest::where('user_id',$member->id)->latest('id')->first()->ticket_number);
  $tickets=Loan::withTrashed()->pluck('ticket_number')->merge(LoanRequest::withTrashed()->pluck('ticket_number'));
  $this->assertSame($tickets->count(),$tickets->unique()->count());
 }
}
