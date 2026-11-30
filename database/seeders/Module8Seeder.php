<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\Branch;
use Illuminate\Database\Seeder;

class Module8Seeder extends Seeder
{
    public function run(): void
    {
        $mainBranch = Branch::where('is_main', true)->first() ?? Branch::first();

        // Every active branch needs its own cash / bank / bKash account, otherwise
        // ledger postings for that branch have nothing to move money into.
        $branches = Branch::where('status', 'active')->get();

        if ($branches->isEmpty() && $mainBranch) {
            $branches = collect([$mainBranch]);
        }

        foreach ($branches as $branch) {
            $this->seedBranchAccounts($branch);
        }
    }

    private function seedBranchAccounts(Branch $branch): void
    {
        $branchId = $branch->id;
        $suffix = $branch->is_main ? 'প্রধান শাখা' : $branch->name;

        // Keyed on branch + account type so re-running never creates duplicates.
        Account::firstOrCreate(
            ['branch_id' => $branchId, 'type' => 'cash'],
            [
                'name' => "কাউন্টার ক্যাশ ড্রয়ার (Counter Cash) - {$branch->code}",
                'opening_balance' => 5000.00,
                'current_balance' => 5000.00,
                'status' => 'active',
                'notes' => "কাউন্টার ক্যাশ ড্রয়ার ({$suffix})",
            ]
        );

        Account::firstOrCreate(
            ['branch_id' => $branchId, 'type' => 'bank'],
            [
                'name' => "ইসলামী ব্যাংক বাংলাদেশ (চলতি হিসাব) - {$branch->code}",
                'bank_name' => 'Islami Bank Bangladesh Ltd',
                'branch_name' => 'কাওরান বাজার শাখা',
                'opening_balance' => 50000.00,
                'current_balance' => 50000.00,
                'status' => 'active',
            ]
        );

        Account::firstOrCreate(
            ['branch_id' => $branchId, 'type' => 'bkash'],
            [
                'name' => "বিকাশ মার্চেন্ট ওয়ালেট (bKash Merchant) - {$branch->code}",
                'opening_balance' => 2000.00,
                'current_balance' => 2000.00,
                'status' => 'active',
            ]
        );
    }
}
