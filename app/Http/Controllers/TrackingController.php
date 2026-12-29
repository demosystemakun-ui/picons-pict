<?php

namespace App\Http\Controllers;

use App\Models\ConsumableRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrackingController extends Controller
{
    public function index()
    {
        $requests = ConsumableRequest::with(['items', 'user'])
            ->where('status', 'converted')->latest()->paginate(15);

        return view('consumable-requests.tracking', compact('requests'));
    }

    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'action'         => 'required|in:ordered,arrived,handed_over,reset',
            'handed_over_to' => 'required_if:action,handed_over|nullable|string|max:120',
        ]);

        $req = ConsumableRequest::where('status', 'converted')->findOrFail($id);

        $values = match ($data['action']) {
            'ordered'     => ['ordered_at' => now()],
            'arrived'     => ['arrived_at' => now()],
            'handed_over' => ['handed_over_at' => now(), 'handed_over_to' => $data['handed_over_to']],
            'reset'       => ['ordered_at' => null, 'arrived_at' => null, 'handed_over_at' => null, 'handed_over_to' => null],
        };

        DB::table($req->getTable())->where('id', $req->id)->update($values);

        return back()->with('success', 'Tracking status updated.');
    }
}