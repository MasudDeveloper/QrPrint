<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Services\SystemCrashLogger;
use Illuminate\Http\Request;
use App\Support\PrintStorage;
use Illuminate\Support\Str;

class AgentController extends Controller
{
    protected function authenticateShop(Request $request): ?Shop
    {
        $token = $request->bearerToken() ?: $request->header('X-Agent-Token');
        if (!$token) {
            return null;
        }
        return Shop::where('api_token', $token)->first();
    }

    public function pollJobs(Request $request)
    {
        $shop = $this->authenticateShop($request);
        if (!$shop) {
            return response()->json(['error' => 'Unauthorized shop token'], 401);
        }

        $shop->update(['last_agent_heartbeat_at' => now()]);

        // 1. Check if shop is suspended by super admin
        if (!$shop->is_active) {
            return response()->json([
                'status' => 'suspended',
                'error' => 'account_suspended',
                'shop_status' => 'suspended',
                'shop_name' => $shop->name,
                'message' => 'আপনার প্রতিষ্ঠানটি সুপার এডমিন কর্তৃক সাময়িকভাবে স্থগিত (Suspended) রয়েছে।',
                'jobs' => [],
            ], 403);
        }

        // 2. Check if shop subscription has expired
        if (!$shop->isSubscriptionActive() && !$shop->is_lifetime) {
            return response()->json([
                'status' => 'subscription_expired',
                'error' => 'subscription_expired',
                'shop_status' => 'expired',
                'shop_name' => $shop->name,
                'message' => 'দোকানের সাবস্ক্রিপশন মেয়াদোত্তীর্ণ। সরাসরি স্বয়ংক্রিয় প্রিন্ট পেতে প্যাকেজ রিনিউ করুন।',
                'jobs' => [],
            ], 403);
        }

        // Auto-heal orphaned or stuck spooling jobs (the agent may need minutes for a long document)
        PrintJob::where('shop_id', $shop->id)
            ->where('print_status', 'spooling')
            ->where('updated_at', '<', now()->subMinutes(20))
            ->update([
                'print_status' => 'queued',
            ]);

        $candidateJobs = PrintJob::with('printer')->where('shop_id', $shop->id)
            ->where('payment_status', 'paid')
            ->where('print_status', 'queued')
            ->get();

        $validJobs = [];
        foreach ($candidateJobs as $job) {
            // If the file was deleted (zero retention or manual) or missing on disk,
            // immediately fail it so the agent won't loop on 404 or get stuck in spooling!
            if ($job->is_deleted_from_disk || !PrintStorage::exists($job->file_path)) {
                $job->update([
                    'is_deleted_from_disk' => true,
                    'print_status' => 'failed',
                    'cancel_reason' => 'ফাইলটি সার্ভার ডিস্কে পাওয়া যায়নি (404 Not Found)',
                ]);
                SystemCrashLogger::logCustomError(
                    'MissingPrintFileError',
                    "প্রিন্ট ফাইল সার্ভারে পাওয়া যায়নি: {$job->original_name} ({$job->job_token})",
                    'warning',
                    [
                        'shop_id' => $shop->id,
                        'job_token' => $job->job_token,
                        'file_path' => $job->file_path,
                    ]
                );
                continue;
            }

            // Claim the job in one statement: if two agents poll together only one gets it.
            $claimed = PrintJob::whereKey($job->id)
                ->where('print_status', 'queued')
                ->update(['print_status' => 'spooling']);
            if ($claimed) {
                $validJobs[] = $job;
            }
        }

        $data = collect($validJobs)->map(function ($job) {
            return [
                'job_token' => $job->job_token,
                'file_url' => url('/api/agent/jobs/' . $job->job_token . '/file'),
                'file_name' => $job->file_name,
                'original_name' => $job->original_name,
                'file_type' => $job->file_type,
                'color_mode' => $job->color_mode, // bw or color (for printer routing)
                'is_duplex' => $job->is_duplex,
                'copies' => $job->copies,
                'paper_size' => $job->paper_size,
                'page_range' => $job->page_range,
                'customer_name' => $job->customer_name,
                'pickup_reference' => $job->pickup_reference,
                'is_office_job' => (bool) $job->is_office_job,
                'target_printer' => $job->printer?->system_printer_name,
            ];
        });

        return response()->json([
            'status' => 'ok',
            'shop_name' => $shop->name,
            'jobs' => $data,
        ]);
    }

    public function markJobPrinted(Request $request, $jobToken)
    {
        $shop = $this->authenticateShop($request);
        if (!$shop) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $job = PrintJob::where('shop_id', $shop->id)
            ->where('job_token', $jobToken)
            ->firstOrFail();

        $job->update([
            'print_status' => 'printed',
            'printed_at' => now(),
        ]);

        // Zero retention policy: Clean up temporary file
        PrintStorage::delete($job->file_path);
        if (!PrintStorage::exists($job->file_path)) {
            $job->update(['is_deleted_from_disk' => true]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Job marked as printed and temporary file purged for privacy.',
        ]);
    }

    public function markJobFailed(Request $request, $jobToken)
    {
        $shop = $this->authenticateShop($request);
        if (!$shop) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $job = PrintJob::where('shop_id', $shop->id)
            ->where('job_token', $jobToken)
            ->firstOrFail();

        $errorReason = Str::limit((string) $request->input('error') ?: 'প্রিন্টারে ফাইল পাঠানো ব্যর্থ হয়েছে', 240);

        $job->update([
            'print_status' => 'failed',
            'cancel_reason' => $errorReason,
        ]);

        SystemCrashLogger::logCustomError(
            'PrintSpoolerError',
            "প্রিন্টার এজেন্ট ফেইলিউর ({$job->job_token}): {$errorReason}",
            'error',
            [
                'shop_id' => $shop->id,
                'job_token' => $job->job_token,
                'original_name' => $job->original_name,
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Job marked as failed.',
        ]);
    }

    public function heartbeat(Request $request)
    {
        $shop = $this->authenticateShop($request);
        if (!$shop) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $shop->update(['last_agent_heartbeat_at' => now()]);

        if (!$shop->is_active) {
            return response()->json([
                'status' => 'suspended',
                'error' => 'account_suspended',
                'shop_status' => 'suspended',
                'shop_name' => $shop->name,
                'message' => 'আপনার প্রতিষ্ঠানটি সুপার এডমিন কর্তৃক সাময়িকভাবে স্থগিত (Suspended) রয়েছে।',
                'printers' => [],
            ], 403);
        }

        if (!$shop->isSubscriptionActive() && !$shop->is_lifetime) {
            return response()->json([
                'status' => 'subscription_expired',
                'error' => 'subscription_expired',
                'shop_status' => 'expired',
                'shop_name' => $shop->name,
                'message' => 'দোকানের সাবস্ক্রিপশন মেয়াদোত্তীর্ণ। সরাসরি স্বয়ংক্রিয় প্রিন্ট পেতে প্যাকেজ রিনিউ করুন।',
                'printers' => [],
            ], 403);
        }

        $printersList = $request->input('printers', []);
        $bwPrinter = $request->input('bw_printer');
        $colorPrinter = $request->input('color_printer');
        $photocopyPrinter = $request->input('photocopy_printer');

        // 1. Process B&W selected printer from Windows Agent
        if (!empty($bwPrinter) && $bwPrinter !== '-- উইন্ডোজ ডিফল্ট প্রিন্টার --' && $bwPrinter !== '-- কোনো সাদাকালো প্রিন্টার নেই --') {
            Printer::where('shop_id', $shop->id)
                ->where('type', 'bw')
                ->where('system_printer_name', '!=', $bwPrinter)
                ->update(['is_default' => false]);

            Printer::updateOrCreate(
                ['shop_id' => $shop->id, 'system_printer_name' => $bwPrinter],
                [
                    'name' => $bwPrinter,
                    'type' => 'bw',
                    'is_default' => true,
                    'status' => 'online',
                    'last_heartbeat_at' => now(),
                ]
            );
            $shop->update(['has_bw_print' => true]);
        } elseif ($bwPrinter === '-- কোনো সাদাকালো প্রিন্টার নেই --') {
            Printer::where('shop_id', $shop->id)->where('type', 'bw')->update(['status' => 'offline']);
            $shop->update(['has_bw_print' => false]);
        }

        // 2. Process Color selected printer from Windows Agent
        if (!empty($colorPrinter) && $colorPrinter !== '-- উইন্ডোজ ডিফল্ট প্রিন্টার --' && $colorPrinter !== '-- কোনো কালার প্রিন্টার নেই --') {
            Printer::updateOrCreate(
                ['shop_id' => $shop->id, 'system_printer_name' => $colorPrinter],
                [
                    'name' => $colorPrinter,
                    'type' => 'color',
                    'status' => 'online',
                    'last_heartbeat_at' => now(),
                ]
            );
            $shop->update(['has_color_print' => true]);
        } elseif ($colorPrinter === '-- কোনো কালার প্রিন্টার নেই --') {
            Printer::where('shop_id', $shop->id)->where('type', 'color')->update(['status' => 'offline']);
            $shop->update(['has_color_print' => false]);
        }

        // 3. Process Photocopier machine from Windows Agent
        if (!empty($photocopyPrinter) && $photocopyPrinter !== '-- উইন্ডোজ ডিফল্ট প্রিন্টার --' && $photocopyPrinter !== '-- কোনো ফটোকপি মেশিন নেই --') {
            Printer::updateOrCreate(
                ['shop_id' => $shop->id, 'system_printer_name' => $photocopyPrinter],
                [
                    'name' => $photocopyPrinter,
                    'type' => 'photocopy',
                    'status' => 'online',
                    'last_heartbeat_at' => now(),
                ]
            );
            $shop->update(['has_photocopier' => true]);
        } elseif ($photocopyPrinter === '-- কোনো ফটোকপি মেশিন নেই --') {
            Printer::where('shop_id', $shop->id)->where('type', 'photocopy')->update(['status' => 'offline']);
            $shop->update(['has_photocopier' => false]);
        }

        // 3. Keep all installed printers reported by agent online (excluding virtual drivers)
        $virtualKeywords = ['onenote', 'microsoft print to pdf', 'xps document writer', 'fax', 'root print queue'];
        $cleanPrintersList = array_values(array_filter($printersList, function ($p) use ($virtualKeywords) {
            $pLow = strtolower($p);
            foreach ($virtualKeywords as $kw) {
                if (str_contains($pLow, $kw)) return false;
            }
            return true;
        }));

        if (!empty($cleanPrintersList)) {
            Printer::where('shop_id', $shop->id)
                ->whereIn('system_printer_name', $cleanPrintersList)
                ->update([
                    'status' => 'online',
                    'last_heartbeat_at' => now(),
                ]);

            // Prune seeded dummy printers that are not physically installed
            if (!empty($bwPrinter) && $bwPrinter !== '-- উইন্ডোজ ডিফল্ট প্রিন্টার --') {
                Printer::where('shop_id', $shop->id)
                    ->whereIn('system_printer_name', ['HP LaserJet Pro M404dn', 'EPSON L3210 Series'])
                    ->whereNotIn('system_printer_name', $printersList)
                    ->delete();
            }

            // Mark any remaining shop printers not in installed list as offline
            Printer::where('shop_id', $shop->id)
                ->whereNotIn('system_printer_name', $printersList)
                ->update([
                    'status' => 'offline',
                    'is_default' => false,
                ]);
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'Heartbeat received and printers synced successfully',
            'printers' => Printer::where('shop_id', $shop->id)->get(),
        ]);
    }

    public function downloadJobFile(Request $request, $jobToken)
    {
        $shop = $this->authenticateShop($request);
        if (!$shop) {
            return response()->json(['error' => 'Unauthorized shop token'], 401);
        }

        if (!$shop->is_active) {
            return response()->json(['error' => 'Shop is suspended'], 403);
        }

        $job = PrintJob::where('shop_id', $shop->id)
            ->where('job_token', $jobToken)
            ->firstOrFail();

        $storagePath = PrintStorage::path($job->file_path);

        if (!$storagePath) {
            $job->update([
                'is_deleted_from_disk' => true,
                'print_status' => 'failed',
                'cancel_reason' => 'ফাইলটি সার্ভার ডিস্কে পাওয়া যায়নি (404 Not Found)',
            ]);
            return response()->json(['error' => 'File not found on server disk'], 404);
        }

        return response()->file($storagePath, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . basename($job->file_name) . '"'
        ]);
    }
}
