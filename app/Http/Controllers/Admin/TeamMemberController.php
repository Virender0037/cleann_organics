<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreTeamMemberRequest;
use App\Http\Requests\Admin\UpdateTeamMemberRequest;
use App\Models\TeamMember;
use App\Support\ImageSizes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamMemberController extends Controller
{
    public function index(Request $request): View
    {
        $teamMembers = TeamMember::query()
            ->when($request->filled('search'), fn ($query) => $query->where(function ($query) use ($request) {
                $query->where('name', 'like', '%'.$request->string('search').'%')
                    ->orWhere('designation', 'like', '%'.$request->string('search').'%');
            }))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->orderBy('sort_order')
            ->paginate(15)
            ->withQueryString();

        return view('admin.cms.team-members.index', compact('teamMembers'));
    }

    public function create(): View
    {
        return view('admin.cms.team-members.create');
    }

    public function store(StoreTeamMemberRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['sort_order'] = $data['sort_order'] ?? 0;

        if ($request->hasFile('image')) {
            $data['image'] = ImageSizes::store($request->file('image'), 'team-members');
        }

        TeamMember::create($data);

        return redirect()->route('admin.cms.team-members.index')->with('success', 'Team member created.');
    }

    public function edit(TeamMember $teamMember): View
    {
        return view('admin.cms.team-members.edit', compact('teamMember'));
    }

    public function update(UpdateTeamMemberRequest $request, TeamMember $teamMember): RedirectResponse
    {
        $data = $request->validated();
        $data['sort_order'] = $data['sort_order'] ?? 0;

        if ($request->hasFile('image')) {
            if ($teamMember->image) {
                ImageSizes::delete($teamMember->image);
            }

            $data['image'] = ImageSizes::store($request->file('image'), 'team-members');
        }

        $teamMember->update($data);

        return redirect()->route('admin.cms.team-members.index')->with('success', 'Team member updated.');
    }

    public function destroy(TeamMember $teamMember): RedirectResponse
    {
        if ($teamMember->image) {
            ImageSizes::delete($teamMember->image);
        }

        $teamMember->delete();

        return back()->with('success', 'Team member deleted.');
    }
}
