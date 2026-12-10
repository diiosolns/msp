<?php
namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ScopedRecords;
use Illuminate\Http\Request;

class BranchUserController extends Controller
{
    use ScopedRecords;

    private const TABLE = 'branch_user_assignments';
    private const PLATFORM = false;

    public function index(Request $request)
    {
        return $this->browse($request, self::TABLE, self::PLATFORM);
    }

    public function show(Request $request, int $id)
    {
        return $this->findRecord($request, self::TABLE, $id, self::PLATFORM);
    }

    public function create(Request $request)
    {
        return $this->unavailable('Create');
    }

    public function store(Request $request)
    {
        return $this->unavailable('Create');
    }

    public function edit(Request $request, int $id)
    {
        return $this->unavailable('Edit');
    }

    public function update(Request $request, int $id)
    {
        return $this->unavailable('Update');
    }

    public function destroy(Request $request, int $id)
    {
        return $this->unavailable('Delete');
    }
}
