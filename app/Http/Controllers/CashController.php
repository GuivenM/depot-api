<?php

namespace App\Http\Controllers;

use App\Exceptions\DepotException;
use App\Models\CashSession;
use App\Models\Expense;
use App\Services\CashService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;

class CashController extends Controller
{
    public function __construct(private CashService $cash)
    {
    }

    public function current(Request $request)
    {
        $session = $this->cash->current($request->user());

        return ['session' => $session, 'summary' => $session?->summary()];
    }

    /** `uuid` (facultatif) : un renvoi avec le même uuid rend la caisse déjà ouverte au lieu d'échouer. */
    public function open(Request $request)
    {
        $data = $request->validate([
            'opening_amount' => 'required|integer|min:0',
            'uuid'           => 'nullable|uuid',
        ]);

        $user = $request->user();
        $uuid = $data['uuid'] ?? null;

        if ($existing = $this->openedWith($uuid, $user->id)) {
            return ['session' => $existing, 'summary' => $existing->summary()];
        }

        try {
            $session = $this->cash->open($user, $data['opening_amount'], $uuid);
        } catch (UniqueConstraintViolationException $e) {
            if ($existing = $this->openedWith($uuid, $user->id)) {
                return ['session' => $existing, 'summary' => $existing->summary()];
            }
            throw $e;
        }

        return response()->json(['session' => $session, 'summary' => $session->summary()], 201);
    }

    /**
     * Clôture de sa propre caisse ; le gérant peut clôturer celle d'un autre (session_id).
     * `uuid` (facultatif) : un renvoi avec le même uuid rend la clôture déjà faite.
     */
    public function close(Request $request)
    {
        $data = $request->validate([
            'counted_cash' => 'required|integer|min:0',
            'note'         => 'nullable|string|max:255',
            'session_id'   => 'nullable|integer|exists:cash_sessions,id',
            'uuid'         => 'nullable|uuid',
        ]);

        $user = $request->user();
        $uuid = $data['uuid'] ?? null;

        if ($uuid && $done = CashSession::where('close_uuid', $uuid)->first()) {
            return ['session' => $done, 'summary' => $done->summary()];
        }

        if (isset($data['session_id']) && $user->role === 'gerant') {
            $session = CashSession::findOrFail($data['session_id']);
        } else {
            $session = $this->cash->current($user) ?? throw DepotException::noOpenCashSession();
        }

        try {
            $closed = $this->cash->close($session, $user, $data['counted_cash'], $data['note'] ?? null, $uuid);
        } catch (UniqueConstraintViolationException $e) {
            if ($uuid && $done = CashSession::where('close_uuid', $uuid)->first()) {
                return ['session' => $done, 'summary' => $done->summary()];
            }
            throw $e;
        }

        return ['session' => $closed, 'summary' => $closed->summary()];
    }

    /** `uuid` (facultatif) : un renvoi avec le même uuid ne compte pas la dépense deux fois. */
    public function expense(Request $request)
    {
        $data = $request->validate([
            'category' => 'required|string|max:60',
            'amount'   => 'required|integer|min:1',
            'note'     => 'nullable|string|max:255',
            'uuid'     => 'nullable|uuid',
        ]);

        $uuid = $data['uuid'] ?? null;

        if ($uuid && $existing = Expense::where('uuid', $uuid)->first()) {
            return response()->json($existing);
        }

        try {
            $expense = $this->cash->addExpense($request->user(), $data['category'], $data['amount'], $data['note'] ?? null, $uuid);
        } catch (UniqueConstraintViolationException $e) {
            if ($existing = Expense::where('uuid', $uuid)->first()) {
                return response()->json($existing);
            }
            throw $e;
        }

        return response()->json($expense, 201);
    }

    private function openedWith(?string $uuid, int $userId): ?CashSession
    {
        return $uuid ? CashSession::where('open_uuid', $uuid)->where('user_id', $userId)->first() : null;
    }
}
