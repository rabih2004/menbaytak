<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Ticket;
use App\Services\Trust\SupportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** "Report a problem" with photos; status log and GPS trail attach automatically. */
class SupportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tickets = $request->user()->tickets()->latest()->paginate(20);

        return response()->json($tickets->through(fn (Ticket $t) => [
            'id' => $t->id,
            'number' => $t->number,
            'subject' => $t->subject,
            'category' => $t->category->toArray(),
            'status' => $t->status->toArray(),
            'order_id' => $t->order_id,
            'created_at' => $t->created_at->toIso8601String(),
        ]));
    }

    public function store(Request $request, SupportService $support): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['nullable', 'integer'],
            'category' => ['required', Rule::enum(TicketCategory::class)],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'max:2000'],
            'photos' => ['sometimes', 'array', 'max:5'],
            'photos.*' => ['image', 'max:6144'],
        ]);

        $order = isset($data['order_id']) ? Order::findOrFail($data['order_id']) : null;
        abort_if($order && $order->customer_id !== $request->user()->id, 404);

        $ticket = $support->open($request->user(), 'customer', $data, $order, $request->file('photos', []));

        return response()->json(['data' => ['id' => $ticket->id, 'number' => $ticket->number]], 201);
    }

    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless($ticket->opened_by_id === $request->user()->id, 404);

        return response()->json(['data' => [
            'id' => $ticket->id,
            'number' => $ticket->number,
            'subject' => $ticket->subject,
            'status' => $ticket->status->toArray(),
            'resolution' => $ticket->resolution,
            'messages' => $ticket->messages()->where('is_internal', false)->with('user:id,name,is_staff')->get()->map(fn ($m) => [
                'body' => $m->body,
                'from_support' => $m->user->is_staff,
                'at' => $m->created_at->toIso8601String(),
            ]),
        ]]);
    }

    public function reply(Request $request, Ticket $ticket): JsonResponse
    {
        abort_unless($ticket->opened_by_id === $request->user()->id, 404);
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        $ticket->messages()->create(['user_id' => $request->user()->id, 'body' => $data['message']]);
        $ticket->update(['status' => 'open']);

        return response()->json(['message' => 'ok'], 201);
    }
}
