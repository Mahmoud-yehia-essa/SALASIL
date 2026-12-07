<?php

namespace App\Http\Controllers;

use App\Models\QuoteFeedback;
use Illuminate\Http\Request;

class QuoteFeedbackController extends Controller
{
    public function AllQuoteFeedbacks()
    {
        $feedbacks = QuoteFeedback::with(['user', 'scheduledTrip'])
            ->latest()
            ->get();

        $counts = [
            'total'         => $feedbacks->count(),
            'new'           => $feedbacks->where('status', 'new')->count(),
            'expensive'     => $feedbacks->where('reason_code', 'expensive')->count(),
            'not_ready'     => $feedbacks->where('reason_code', 'not_ready')->count(),
            'just_checking' => $feedbacks->where('reason_code', 'just_checking')->count(),
        ];

        return view('admin.backend.quote_feedback.all_feedbacks', compact('feedbacks', 'counts'));
    }

    public function ChangeStatusAjax(Request $request)
    {
        $feedback = QuoteFeedback::find($request->input('id'));
        if (!$feedback) {
            return response()->json(['status' => 'error', 'message' => 'Feedback not found.'], 404);
        }

        $status = (string) $request->input('status', 'reviewed');
        if (!in_array($status, ['new', 'reviewed', 'contacted', 'closed'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Invalid status.'], 422);
        }

        $feedback->status = $status;
        if ($request->has('admin_notes')) {
            $feedback->admin_notes = $request->input('admin_notes');
        }
        $feedback->save();

        return response()->json([
            'status'  => 'success',
            'message' => 'Status updated successfully.',
        ]);
    }

    public function DeleteQuoteFeedback($id)
    {
        $feedback = QuoteFeedback::findOrFail($id);
        $feedback->delete();

        return redirect()->route('all.quote.feedbacks')->with([
            'message'    => 'Quote Feedback Deleted Successfully!',
            'alert-type' => 'success',
        ]);
    }
}
