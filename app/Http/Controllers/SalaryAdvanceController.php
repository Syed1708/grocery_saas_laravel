<?php

namespace App\Http\Controllers;

use App\Helpers\LedgerHelper;
use App\Helpers\PaymentMethods;
use App\Models\Branch;
use App\Models\SalaryAdvance;
use App\Models\StaffProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalaryAdvanceController extends Controller
{
    public function index()
    {
        $advances = SalaryAdvance::with('staff.department')->latest('advance_date')->paginate(15);
        $totalPendingAdvance = SalaryAdvance::where('is_deducted', false)->sum('amount');

        return view('advances.index', compact('advances', 'totalPendingAdvance'));
    }

    public function create()
    {
        $staffMembers = StaffProfile::active()->orderBy('name')->get();

        return view('advances.create', compact('staffMembers'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'staff_id' => 'required|exists:staff_profiles,id',
            'advance_date' => 'required|date',
            'amount' => 'required|numeric|gt:0',
            'payment_method' => 'required|string|'.PaymentMethods::rule(),
            'purpose' => 'nullable|string|max:191',
            'notes' => 'nullable|string',
        ]);

        $activeBranchId = session('active_branch_id') ?? Branch::where('is_main', true)->value('id') ?? Branch::first()?->id;
        $validated['branch_id'] = $activeBranchId;

        DB::transaction(function () use ($validated) {
            $advance = SalaryAdvance::create($validated);

            LedgerHelper::postOut(
                $validated['payment_method'],
                (float) $validated['amount'],
                'payroll',
                'SalaryAdvance',
                $advance->id,
                null,
                'অগ্রিম বেতন'
            );
        });

        return redirect()->route('advances.index')->with('success', 'অগ্রিম বেতন / হাওলাত সফলভাবে এন্ট্রি করা হয়েছে!');
    }

    public function destroy(SalaryAdvance $advance)
    {
        if ($advance->is_deducted) {
            return back()->with('error', 'এই অগ্রিম টাকা ইতিমধ্যে মাসিক বেতন থেকে কাটা হয়েছে!');
        }

        DB::transaction(function () use ($advance) {
            LedgerHelper::reverse('SalaryAdvance', $advance->id);
            $advance->delete();
        });

        return redirect()->route('advances.index')->with('success', 'অগ্রিম বেতনের রেকর্ড মুছে ফেলা হয়েছে!');
    }
}
