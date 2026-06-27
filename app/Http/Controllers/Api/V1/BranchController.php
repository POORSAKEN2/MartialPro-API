<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Gym;
use Illuminate\Http\Request;

/** Branches (gym-scoped, W-3). Staff-only writes (route middleware). */
class BranchController extends Controller
{
    public function index()
    {
        return response()->json(['data' => Branch::orderBy('created_at')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'hours' => ['nullable', 'string', 'max:1000'],
        ]);

        $branch = Branch::create($data);
        $this->touch($branch->gym_id);

        return response()->json($branch, 201);
    }

    public function update(Request $request, Branch $branch)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:1000'],
            'hours' => ['nullable', 'string', 'max:1000'],
        ]);

        $branch->update($data);
        $this->touch($branch->gym_id);

        return response()->json($branch);
    }

    public function destroy(Branch $branch)
    {
        $gymId = $branch->gym_id;
        $branch->delete();
        $this->touch($gymId);

        return response()->json(['ok' => true]);
    }

    private function touch(string $gymId): void
    {
        Gym::whereKey($gymId)->update(['last_active_at' => now()]);
    }
}
