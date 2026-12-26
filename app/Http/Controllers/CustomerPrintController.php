<?php

namespace App\Http\Controllers;

use App\Models\Shop;
use App\Models\PrintJob;
use App\Services\DocumentInspector;
use App\Services\JobPaymentService;
use App\Services\NidPdfService;
use App\Support\PageRange;
use App\Support\PrintStorage;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerPrintController extends Controller
{
    private const EMPLOYEE_NAME_MESSAGES = [
        'employee_name.required' => 'আপনার নাম লিখুন। নাম ছাড়া প্রিন্ট দেওয়া যাবে না।',
    ];

    private const PAPER_SIZES = 'A4,Legal,Letter,4x6_passport';

    private const CLOSED_NID = 'এই দোকানে এনআইডি প্রিন্ট সেবাটি বর্তমানে বন্ধ রয়েছে।';

    public function __construct(
        private readonly DocumentInspector $inspector,
        private readonly JobPaymentService $payments,
    ) {
    }

    public function showUploadPage($slug)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if ($shop->is_office_mode) {
            return redirect()->route('customer.office_upload', $slug);
        }

        return view('customer.upload', compact('shop'));
    }

    public function submitJob(Request $request, $slug)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if ($shop->is_office_mode) {
            return redirect()->route('customer.office_upload', $slug);
        }

        $request->validate([
            'document' => 'required|file|max:51200|mimes:pdf,doc,docx,jpg,jpeg,png',
            'color_mode' => 'required|in:bw,color,photocopy',
            'is_duplex' => 'nullable',
            'copies' => 'required|integer|min:1|max:100',
            'total_pages' => 'nullable|integer|min:1|max:5000',
            'doc_total_pages' => 'nullable|integer|min:1|max:5000',
            'page_range' => 'nullable|string|max:100',
            'paper_size' => 'nullable|in:' . self::PAPER_SIZES,
            'customer_name' => 'nullable|string|max:100',
            'pickup_reference' => 'nullable|string|max:100',
            'payment_method' => 'required|in:bkash,nagad,cash',
            'payment_trx_id' => 'nullable|string|max:50',
            'customer_phone' => 'nullable|string|max:20',
        ]);

        $this->ensureModeIsOffered($shop, $request->color_mode);
        $document = $this->inspectDocument($request, $request->file('document'));

        $copies = (int) $request->copies;
        $isDuplex = $request->boolean('is_duplex') && $shop->has_duplex_print;
        $colorMode = $request->color_mode;
        $paperSize = $request->input('paper_size') ?: 'A4';

        if ($paperSize === '4x6_passport') {
            if (!$shop->has_passport_photo) {
                throw ValidationException::withMessages(['paper_size' => 'এই দোকানে পাসপোর্ট ছবি প্রিন্ট সেবাটি বন্ধ রয়েছে।']);
            }
            $unitRate = $shop->rate_photo_passport;
        } elseif ($colorMode === 'photocopy') {
            $unitRate = $isDuplex ? ($shop->rate_photocopy_double / 2) : $shop->rate_photocopy_single;
        } elseif ($colorMode === 'bw') {
            $unitRate = $isDuplex ? ($shop->rate_bw_double / 2) : $shop->rate_bw_single;
        } else {
            $unitRate = $isDuplex ? ($shop->rate_color_double / 2) : $shop->rate_color_single;
        }
        $totalAmount = round($document['pages'] * $unitRate * $copies, 2);

        $trxId = $this->customerTrxId($request);
        if ($trxId && $rejection = $this->payments->rejection($shop, $trxId, $totalAmount)) {
            return back()->withInput()->with('error_alert', $rejection);
        }

        $fileName = 'job_' . time() . '_' . Str::random(8) . '.' . $document['extension'];
        $path = $request->file('document')->storeAs('print_uploads', $fileName, PrintStorage::DISK);

        $job = PrintJob::create([
            'shop_id' => $shop->id,
            'job_token' => $this->newJobToken(),
            'customer_name' => $request->input('customer_name') ?: 'কাস্টমার',
            'customer_phone' => $request->customer_phone,
            'pickup_reference' => $request->input('pickup_reference'),
            'file_name' => $fileName,
            'original_name' => $this->displayName($request->file('document')),
            'file_path' => $path,
            'file_type' => $document['extension'],
            'total_pages' => $document['pages'],
            'copies' => $copies,
            'color_mode' => $colorMode,
            'is_duplex' => $isDuplex,
            'paper_size' => $paperSize,
            'page_range' => $document['page_range'],
            'total_amount' => $totalAmount,
            'needs_review' => !$document['verified'],
            'payment_method' => $request->payment_method,
            'payment_trx_id' => $trxId,
            'payment_status' => 'pending',
            'print_status' => 'queued',
        ]);

        // Released at once when the shop's phone has already reported this payment;
        // otherwise the SMS webhook releases it when the payment arrives.
        if ($trxId) {
            $this->payments->settle($job, $trxId);
        }

        return redirect()->route('customer.status', $job->job_token);
    }

    public function showNidUploadPage($slug)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if ($shop->is_office_mode) {
            return redirect()->route('customer.office_nid_upload', $slug);
        }

        if (!$shop->has_nid_print) {
            return redirect()->route('customer.upload', $slug)->with('error_alert', self::CLOSED_NID);
        }

        return view('customer.nid_upload', compact('shop'));
    }

    public function submitNidJob(Request $request, $slug, NidPdfService $nidPdfService)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if ($shop->is_office_mode) {
            return redirect()->route('customer.office_nid_upload', $slug);
        }

        if (!$shop->has_nid_print) {
            return redirect()->route('customer.upload', $slug)->with('error_alert', self::CLOSED_NID);
        }

        // Auto-fill fallback defaults to avoid unexpected validation blocks
        $request->merge([
            'payment_method' => $request->input('payment_method', 'cash') ?: 'cash',
            'color_mode'     => $request->input('color_mode', 'bw') ?: 'bw',
            'copies'         => max(1, min(100, (int) $request->input('copies', 1))),
        ]);

        $request->validate([
            'color_mode' => 'required|in:bw,color',
            'copies' => 'required|integer|min:1|max:100',
            'customer_name' => 'nullable|string|max:100',
            'pickup_reference' => 'nullable|string|max:100',
            'payment_method' => 'required|in:bkash,nagad,cash',
            'payment_trx_id' => 'nullable|string|max:50',
            'customer_phone' => 'nullable|string|max:20',
        ]);

        $copies = (int) $request->copies;
        $colorMode = $request->color_mode;

        if ($colorMode === 'bw') {
            $unitRate = (float) $shop->rate_nid_bw ?: (float) $shop->rate_bw_single;
        } else {
            $unitRate = (float) $shop->rate_nid_color ?: (float) $shop->rate_color_single;
        }
        $totalAmount = round($unitRate * $copies, 2);

        $trxId = $this->customerTrxId($request);
        if ($trxId && $rejection = $this->payments->rejection($shop, $trxId, $totalAmount)) {
            return back()->withInput()->with('error_alert', $rejection);
        }

        $path = $this->buildNidPdf($request, $nidPdfService, $colorMode, 'job_nid_');

        $job = PrintJob::create([
            'shop_id' => $shop->id,
            'job_token' => $this->newJobToken(),
            'customer_name' => $request->input('customer_name') ?: 'এনআইডি কাস্টমার',
            'customer_phone' => $request->customer_phone,
            'pickup_reference' => $request->input('pickup_reference'),
            'file_name' => basename($path),
            'original_name' => 'NID_Card_' . date('Ymd_His') . '.pdf',
            'file_path' => $path,
            'file_type' => 'pdf',
            'total_pages' => 1,
            'copies' => $copies,
            'color_mode' => $colorMode,
            'is_duplex' => false,
            'paper_size' => 'A4',
            'page_range' => '1',
            'total_amount' => $totalAmount,
            'payment_method' => $request->payment_method,
            'payment_trx_id' => $trxId,
            'payment_status' => 'pending',
            'print_status' => 'queued',
        ]);

        if ($trxId) {
            $this->payments->settle($job, $trxId);
        }

        return redirect()->route('customer.status', $job->job_token);
    }

    /*
    |--------------------------------------------------------------------------
    | Office / Corporate Internal Printing (Zero Payment, Instant Auto-Print)
    |--------------------------------------------------------------------------
    | Free printing: every action below must refuse shops that are not offices.
    */

    public function showOfficeUploadPage($slug)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if (!$shop->is_office_mode) {
            return redirect()->route('customer.upload', $slug);
        }

        return view('customer.office_upload', compact('shop'));
    }

    public function submitOfficeJob(Request $request, $slug)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if (!$shop->is_office_mode) {
            return redirect()->route('customer.upload', $slug);
        }

        $request->validate([
            'document' => 'required|file|max:51200|mimes:pdf,doc,docx,jpg,jpeg,png',
            'color_mode' => 'required|in:bw,color,photocopy',
            'is_duplex' => 'nullable',
            'copies' => 'required|integer|min:1|max:100',
            'total_pages' => 'nullable|integer|min:1|max:5000',
            'doc_total_pages' => 'nullable|integer|min:1|max:5000',
            'page_range' => 'nullable|string|max:100',
            'paper_size' => 'nullable|in:' . self::PAPER_SIZES,
            'employee_name' => 'required|string|max:100',
            'pickup_reference' => 'nullable|string|max:100',
        ], self::EMPLOYEE_NAME_MESSAGES);

        $document = $this->inspectDocument($request, $request->file('document'));

        $fileName = 'office_' . time() . '_' . Str::random(8) . '.' . $document['extension'];
        $path = $request->file('document')->storeAs('print_uploads', $fileName, PrintStorage::DISK);

        $job = PrintJob::create([
            'shop_id' => $shop->id,
            'job_token' => $this->newJobToken(),
            'customer_name' => $request->input('employee_name'),
            'customer_phone' => null,
            'pickup_reference' => $request->input('pickup_reference'),
            'file_name' => $fileName,
            'original_name' => $this->displayName($request->file('document')),
            'file_path' => $path,
            'file_type' => $document['extension'],
            'total_pages' => $document['pages'],
            'copies' => (int) $request->copies,
            'color_mode' => $request->color_mode,
            'is_duplex' => $request->boolean('is_duplex'),
            'paper_size' => $request->input('paper_size') ?: 'A4',
            'page_range' => $document['page_range'],
            'total_amount' => 0.00,
            'payment_method' => 'cash',
            'payment_trx_id' => 'OFFICE-INTERNAL',
            'payment_status' => 'paid', // Auto-approved: Office zero-friction print
            'print_status' => 'queued', // Spooled straight to the shared printer!
            'is_office_job' => true,
        ]);

        return redirect()->route('customer.status', $job->job_token);
    }

    public function showOfficeNidUploadPage($slug)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if (!$shop->is_office_mode) {
            return redirect()->route('customer.nid_upload', $slug);
        }

        if (!$shop->has_nid_print) {
            return redirect()->route('customer.office_upload', $slug)->with('error_alert', self::CLOSED_NID);
        }

        return view('customer.office_nid_upload', compact('shop'));
    }

    public function submitOfficeNidJob(Request $request, $slug, NidPdfService $nidPdfService)
    {
        $shop = Shop::where('slug', $slug)->firstOrFail();
        if (!$shop->is_active || !$shop->isSubscriptionActive()) {
            return response()->view('customer.shop_closed', compact('shop'), 403);
        }

        if (!$shop->is_office_mode) {
            return redirect()->route('customer.nid_upload', $slug);
        }

        if (!$shop->has_nid_print) {
            return redirect()->route('customer.office_upload', $slug)->with('error_alert', self::CLOSED_NID);
        }

        $request->validate([
            'color_mode' => 'required|in:bw,color',
            'copies' => 'required|integer|min:1|max:100',
            'employee_name' => 'required|string|max:100',
            'pickup_reference' => 'nullable|string|max:100',
        ], self::EMPLOYEE_NAME_MESSAGES);

        $path = $this->buildNidPdf($request, $nidPdfService, $request->color_mode, 'office_nid_');

        $job = PrintJob::create([
            'shop_id' => $shop->id,
            'job_token' => $this->newJobToken(),
            'customer_name' => $request->input('employee_name'),
            'customer_phone' => null,
            'pickup_reference' => $request->input('pickup_reference'),
            'file_name' => basename($path),
            'original_name' => 'Office_NID_' . date('Ymd_His') . '.pdf',
            'file_path' => $path,
            'file_type' => 'pdf',
            'total_pages' => 1,
            'copies' => (int) $request->copies,
            'color_mode' => $request->color_mode,
            'is_duplex' => false,
            'paper_size' => 'A4',
            'page_range' => '1',
            'total_amount' => 0.00,
            'payment_method' => 'cash',
            'payment_trx_id' => 'OFFICE-INTERNAL',
            'payment_status' => 'paid',
            'print_status' => 'queued',
            'is_office_job' => true,
        ]);

        return redirect()->route('customer.status', $job->job_token);
    }

    private function newJobToken(): string
    {
        return 'PS-' . strtoupper(Str::random(8));
    }

    private function displayName(UploadedFile $file): string
    {
        return Str::limit($file->getClientOriginalName(), 200, '…');
    }

    private function customerTrxId(Request $request): ?string
    {
        if (!in_array($request->payment_method, ['bkash', 'nagad'], true)) {
            return null;
        }

        return strtoupper(preg_replace('/\s+/', '', (string) $request->input('payment_trx_id'))) ?: null;
    }

    private function ensureModeIsOffered(Shop $shop, string $colorMode): void
    {
        $offered = match ($colorMode) {
            'color' => $shop->has_color_print,
            'photocopy' => $shop->has_photocopier,
            // The page falls back to B&W when the shop has switched every mode off.
            default => $shop->has_bw_print || (!$shop->has_color_print && !$shop->has_photocopier),
        };

        if (!$offered) {
            throw ValidationException::withMessages(['color_mode' => 'এই দোকানে নির্বাচিত প্রিন্ট মোডটি বর্তমানে চালু নেই।']);
        }
    }

    /**
     * The pages to bill are counted here from the file itself. When that is not possible
     * the customer's number is used and the job is marked for the shopkeeper to check.
     *
     * @return array{extension: string, pages: int, page_range: ?string, verified: bool}
     */
    private function inspectDocument(Request $request, UploadedFile $file): array
    {
        $extension = $this->inspector->extension($file);
        $counted = $this->inspector->pageCount($file->getRealPath(), $extension);
        $claimed = max(1, (int) $request->input('doc_total_pages'), (int) $request->input('total_pages'));

        // The page count stored in a Word file can be outdated, so the higher number counts.
        $pages = in_array($extension, ['doc', 'docx'], true) ? max($claimed, (int) $counted) : ($counted ?? $claimed);

        $pageRange = null;
        $rangeText = trim((string) $request->input('page_range'));
        if ($rangeText !== '' && $counted !== 1) {
            // The Windows agent prints Word files whole, so a range would be billed but not honoured.
            if (in_array($extension, ['doc', 'docx'], true)) {
                throw ValidationException::withMessages(['page_range' => 'ওয়ার্ড ফাইলে নির্দিষ্ট পেজ বাছাই করা যায় না। ফাইলটি PDF করে দিন অথবা সব পেজ প্রিন্ট করুন।']);
            }

            $range = PageRange::parse($rangeText, $pages);
            if (!$range) {
                throw ValidationException::withMessages(['page_range' => "পেজ রেঞ্জ সঠিক নয়। এই ফাইলে মোট {$pages} পেজ আছে, উদাহরণ: 1-5, 8"]);
            }
            $pageRange = $range->value;
            $pages = $range->count;
        }

        return [
            'extension' => $extension,
            'pages' => $pages,
            'page_range' => $pageRange,
            'verified' => $counted !== null,
        ];
    }

    /** Build the A4 sheet with both sides of the card and return its path on the private disk. */
    private function buildNidPdf(Request $request, NidPdfService $nidPdfService, string $colorMode, string $prefix): string
    {
        $request->validate([
            'front_file' => 'nullable|file|max:15360|mimes:jpg,jpeg,png,webp',
            'back_file' => 'nullable|file|max:15360|mimes:jpg,jpeg,png,webp',
            'front_cropped_data' => 'nullable|string|max:20000000',
            'back_cropped_data' => 'nullable|string|max:20000000',
        ]);

        $front = $this->imageInput($request, 'front');
        $back = $this->imageInput($request, 'back');
        if ($front === null || $back === null) {
            throw ValidationException::withMessages([
                'front_file' => 'এনআইডি কার্ডের সামনের অংশ (Front) এবং পেছনের অংশ (Back) উভয় পাশের ছবি সঠিকভাবে প্রদান করতে হবে।',
            ]);
        }

        $path = 'print_uploads/' . $prefix . time() . '_' . Str::random(8) . '.pdf';
        PrintStorage::disk()->makeDirectory('print_uploads');

        $frontPath = tempnam(sys_get_temp_dir(), 'nid');
        $backPath = tempnam(sys_get_temp_dir(), 'nid');
        try {
            file_put_contents($frontPath, $front);
            file_put_contents($backPath, $back);
            $nidPdfService->generateA4NidPdf($frontPath, $backPath, $colorMode, PrintStorage::disk()->path($path));
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['front_file' => 'এনআইডি প্রিন্ট ফাইল তৈরি করতে সমস্যা হয়েছে। অনুগ্রহ করে JPG বা PNG ছবি দিয়ে আবার চেষ্টা করুন।']);
        } finally {
            @unlink($frontPath);
            @unlink($backPath);
        }

        return $path;
    }

    private function imageInput(Request $request, string $side): ?string
    {
        $data = $request->input("{$side}_cropped_data");
        if (is_string($data) && $data !== '') {
            $binary = base64_decode(Str::after($data, ','), true);
            if ($binary !== false && strlen($binary) > 50) {
                return $binary;
            }
        }

        $file = $request->file("{$side}_file");

        return $file ? file_get_contents($file->getRealPath()) : null;
    }

    public function jobStatus($jobToken)
    {
        $job = PrintJob::with('shop')->where('job_token', $jobToken)->firstOrFail();
        return view('customer.status', compact('job'));
    }

    public function apiJobStatus($jobToken)
    {
        $job = PrintJob::where('job_token', $jobToken)->firstOrFail();
        return response()->json([
            'job_token' => $job->job_token,
            'payment_status' => $job->payment_status,
            'print_status' => $job->print_status,
            'cancel_reason' => $job->cancel_reason,
            'total_amount' => $job->total_amount,
            'printed_at' => $job->printed_at ? $job->printed_at->format('h:i A') : null,
        ]);
    }

    /**
     * AI-powered document / NID auto-crop API gateway.
     */
    public function autoCropDocument(Request $request)
    {
        return $this->askAi($request, 'auto-crop-document', fn ($response) => response()->json([
            'success' => true,
            'image_data' => 'data:image/jpeg;base64,' . base64_encode($response->body()),
            'source' => 'python_ai',
        ]));
    }

    /**
     * AI-powered document / NID 4-corner detection API gateway.
     */
    public function detectDocumentCorners(Request $request)
    {
        return $this->askAi($request, 'detect-document-corners', fn ($response) => response()->json($response->json()));
    }

    private function askAi(Request $request, string $endpoint, \Closure $onSuccess)
    {
        $request->validate([
            'file' => 'nullable|file|max:15360|mimes:jpg,jpeg,png,webp',
            'image' => 'nullable|file|max:15360|mimes:jpg,jpeg,png,webp',
            'image_data' => 'nullable|string|max:20000000',
        ]);

        $file = $request->file('file') ?? $request->file('image');
        $content = $file
            ? file_get_contents($file->getRealPath())
            : base64_decode(Str::after((string) $request->input('image_data'), ','), true);

        if (!$content || !@getimagesizefromstring($content)) {
            return response()->json([
                'success' => false,
                'message' => 'কোনো ছবি পাওয়া যায়নি। অনুগ্রহ করে ফাইল আপলোড বা পেস্ট করুন।',
            ], 400);
        }

        try {
            $response = Http::withHeaders(['x-api-key' => (string) config('services.python_ai.key')])
                ->withOptions(['allow_redirects' => ['max' => 5, 'strict' => true, 'protocols' => ['http', 'https']]])
                ->timeout(30)
                ->attach('file', $content, 'document.jpg')
                ->post($this->getAiEndpointUrl($endpoint));
        } catch (\Exception $e) {
            Log::warning("AI service unreachable ({$endpoint}): " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'AI সার্ভারে সংযোগ করা যায়নি। ছবিটি নিজে ক্রপ করে নিন।',
            ]);
        }

        if ($response->successful()) {
            return $onSuccess($response);
        }

        return response()->json([
            'success' => false,
            'message' => 'AI প্রসেস করতে ব্যর্থ হয়েছে (স্ট্যাটাস: ' . $response->status() . ')',
        ]);
    }

    /**
     * Resolve the target URL for a given AI endpoint.
     * Supports both direct FastAPI URLs (e.g. http://127.0.0.1:8000/endpoint)
     * and VPS PHP proxy URLs (e.g. http://importentapi.rootvabd.com/python_api/proxy.php?endpoint=...)
     */
    public function getAiEndpointUrl(string $endpoint): string
    {
        $rawUrl = config('services.python_ai.url', 'https://importentapi.rootvabd.com/python_api/proxy.php');
        $rawUrl = trim($rawUrl);

        // Always auto-upgrade HTTP to HTTPS for remote VPS domains (especially rootvabd.com)
        // to prevent 301 redirects from dropping POST request payloads and triggering 405 Method Not Allowed
        if (preg_match('/^http:\/\/([^\/]*rootvabd\.com)/i', $rawUrl)) {
            $rawUrl = preg_replace('/^http:\/\//i', 'https://', $rawUrl);
        }

        // If the URL already contains proxy.php or has query parameters:
        if (str_contains($rawUrl, 'proxy.php') || str_contains($rawUrl, '?endpoint=')) {
            // Strip any existing ?endpoint=... or &endpoint=...
            $baseUrl = preg_replace('/(\?|&)endpoint=[^&]*/', '', $rawUrl);
            $separator = str_contains($baseUrl, '?') ? '&' : '?';
            return $baseUrl . $separator . 'endpoint=' . urlencode($endpoint);
        }

        // Standard direct FastAPI endpoint
        return rtrim($rawUrl, '/') . '/' . ltrim($endpoint, '/');
    }
}
