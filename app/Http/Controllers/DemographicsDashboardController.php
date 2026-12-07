<?php
namespace App\Http\Controllers;
use App\Services\Analytics\DemographicsAnalytics;
use App\Support\Audit;
use App\Support\DateRange;
use App\Models\Patient;
use App\Services\Notifier;
use Illuminate\Http\Request;
class DemographicsDashboardController extends Controller
{
 public function index(){Audit::log('view','pat_patients',null,'Admin opened patient demographics dashboard');return view('admin.demographics');}
 public function data(Request $request,DemographicsAnalytics $analytics){return response()->json($analytics->data(DateRange::fromRequest($request)));}

 public function sendRecall(Request $request, Patient $patient)
 {
  abort_if($patient->deleted_at !== null, 404);
  abort_if(! $patient->email, 422, 'This patient does not have an e-mail address on file.');
  $log = Notifier::queue('recall_reminder', $patient->email, [
   'patient_name' => $patient->full_name,
   'first_name' => $patient->first_name,
   'action_url' => route('appointments.mine'),
  ], $patient->user_id);
  if (! $log || $log->status === 'failed') return back()->with('error', 'The recall e-mail could not be queued. Check that the recall template is active.');
  Audit::log('send','pat_patients',$patient->patient_id,'Admin sent a recall reminder e-mail');
  return back()->with('status', 'Recall e-mail queued for '.$patient->full_name.'.');
 }
}
