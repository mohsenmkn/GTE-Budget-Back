<?php

namespace Modules\Auth\App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Auth\App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Str;
use App\Services\BudgetAccessService;

class AuthService
{
    public function __construct(private BudgetAccessService $budgetAccess)
    {
    }
    /**
     * ط¬ط³طھط¬ظˆغŒ ع©ط§ط±ط¨ط± ط§ط¨طھط¯ط§ ط¯ط± ط¯غŒطھط§ط¨غŒط³ ظ„ظˆع©ط§ظ„طŒ ط³ظ¾ط³ ط¯ط± ع¯ط³طھط±ط§ط¨
     *
     */

    public function login(array $credentials)
    {
        $user = User::where('mobile', $credentials['mobile'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'mobile' => ['ط´ظ…ط§ط±ظ‡ ظ…ظˆط¨ط§غŒظ„ غŒط§ ع©ظ„ظ…ظ‡ ط¹ط¨ظˆط± ط§ط´طھط¨ط§ظ‡ ط§ط³طھ.'],
            ]);
        }

        if (!$user->canLogin() || !$this->budgetAccess->canUseSupervisorAuth($user)) {
            throw ValidationException::withMessages([
                'mobile' => ['ط§غŒظ† ط­ط³ط§ط¨ ط§ط¬ط§ط²ظ‡ ظˆط±ظˆط¯ ط¨ظ‡ ط³ط§ظ…ط§ظ†ظ‡ ط±ط§ ظ†ط¯ط§ط±ط¯.'],
            ]);
        }

        $this->budgetAccess->ensureProposalRole($user);

        $token = $user->createToken('erp_omrani_token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token
        ];
    }

    /**
     * طھظˆظ„غŒط¯ ظˆ ط§ط±ط³ط§ظ„ OTP
     */
    public function sendOtp(string $mobile): array
    {
        $user = User::where('mobile', $mobile)->first();

        if (!$user) {
            throw ValidationException::withMessages([
                'mobile' => ['ع©ط§ط±ط¨ط±غŒ ط¨ط§ ط§غŒظ† ط´ظ…ط§ط±ظ‡ ظ‡ظ…ط±ط§ظ‡ غŒط§ظپطھ ظ†ط´ط¯.']
            ]);
        }

        if (!$user->canLogin() || !$this->budgetAccess->canUseSupervisorAuth($user)) {
            throw ValidationException::withMessages([
                'mobile' => ['فقط سرپرستان واحد مجاز به دریافت کد و ورود به سامانه بودجه هستند.']
            ]);
        }

        // طھظˆظ„غŒط¯ ع©ط¯ 5 ط±ظ‚ظ…غŒ
        $otp = str_pad(random_int(0, 99999), 5, '0', STR_PAD_LEFT);

        $user->otp_code = $otp;
        $user->otp_expires_at = Carbon::now()->addMinutes(5);
        $user->save();

        // ط§ط±ط³ط§ظ„ ظ¾غŒط§ظ…ع© ط§ط² ط·ط±غŒظ‚ ط³ط±ظˆغŒط³ Msgway
        $smsSent = $this->sendSmsViaMsgway($mobile, $otp);

        if (!$smsSent) {
            $user->forceFill(['otp_code' => null, 'otp_expires_at' => null])->save();
            throw new \RuntimeException('ط§ط±ط³ط§ظ„ ع©ط¯ طھط§غŒغŒط¯ ط§ظ†ط¬ط§ظ… ظ†ط´ط¯.');
        }

        return [
            'message' => 'ع©ط¯ طھط§غŒغŒط¯ ط§ط±ط³ط§ظ„ ط´ط¯.',
            'expires_in' => 300 // 5 ط¯ظ‚غŒظ‚ظ‡ ط¨ظ‡ ط«ط§ظ†غŒظ‡
        ];
    }

    /**
     * ط¨ط±ط±ط³غŒ طµط­طھ OTP
     */
    public function verifyOtp(string $mobile, string $otp): User
    {
        $user = User::where('mobile', $mobile)->first();

        if (!$user || $user->otp_code !== $otp || Carbon::now()->isAfter($user->otp_expires_at)) {
            throw ValidationException::withMessages([
                'otp' => ['ع©ط¯ طھط§غŒغŒط¯ ظ†ط§ظ…ط¹طھط¨ط± غŒط§ ظ…ظ†ظ‚ط¶غŒ ط´ط¯ظ‡ ط§ط³طھ.']
            ]);
        }

        if (!$user->canLogin() || !$this->budgetAccess->canUseSupervisorAuth($user)) {
            throw ValidationException::withMessages([
                'otp' => ['این کاربر سمت سرپرستی ندارد و اجازه ورود به سامانه بودجه را ندارد.']
            ]);
        }

        $this->budgetAccess->ensureProposalRole($user);

        return $user;
    }

    /**
     * طھط؛غŒغŒط± ط±ظ…ط² ط¹ط¨ظˆط±
     */
    public function resetPassword(User $user, string $password): void
    {
        if (!$user->canLogin() || !$this->budgetAccess->canUseSupervisorAuth($user)) {
            throw ValidationException::withMessages([
                'mobile' => ['فقط سرپرستان واحد مجاز به تغییر رمز سامانه بودجه هستند.']
            ]);
        }

        $user->password = Hash::make($password);
        $user->otp_code = null;
        $user->otp_expires_at = null;
        $user->save();
        $this->budgetAccess->ensureProposalRole($user);
    }

    /**
     * ظ…طھط¯ ط®طµظˆطµغŒ ط§ط±ط³ط§ظ„ ظ¾غŒط§ظ…ع© ط§ط² ط·ط±غŒظ‚ Msgway
     */
    /**
     * ظ…طھط¯ ط®طµظˆطµغŒ ط§ط±ط³ط§ظ„ ظ¾غŒط§ظ…ع© ط§ط² ط·ط±غŒظ‚ Msgway
     */
    private function sendSmsViaMsgway(string $mobile, string $code): bool
    {
        $apiKey = (string) config('services.msgway.api_key');
        if ($apiKey === '') {
            Log::error('Msgway API key is not configured.');
            return false;
        }
        $params = [
            "mobile" => $mobile,
            "method" => "sms",
            "provider" => (int) config('services.msgway.provider', 0),
            "templateID" => (int) config('services.msgway.template_id_default', 0),
            "params" => [
                $code,
            ]
        ];
        try {
            $response = Http::timeout(15)
                ->withHeaders(['apiKey' => $apiKey])
                ->post('https://api.msgway.com/send', $params);
        } catch (\Throwable $e) {
            Log::error("SMS request failed for {$mobile}: {$e->getMessage()}");
            return false;
        }

        Log::info("SMS Response for {$mobile} (HTTP {$response->status()}): " . $response->body());

        return $response->successful();
    }




    public function findOrCreateUser(string $mobile): array
    {
        try {
            // ط¬ط³طھط¬ظˆ ط¯ط± ط¯غŒطھط§ط¨غŒط³ ظ„ظˆع©ط§ظ„
            $user = User::where('mobile', $mobile)->first();

            if ($user) {
                return [
                    'found' => true,
                    'source' => 'local',
                    'user' => $user,
                    'message' => 'ع©ط§ط±ط¨ط± ط¯ط± ط³غŒط³طھظ… غŒط§ظپطھ ط´ط¯.'
                ];
            }

            // ط¬ط³طھط¬ظˆ ط¯ط± ع¯ط³طھط±ط§ط¨
            $gtarabarEmployee = $this->searchInGtarabar($mobile);

            if (!$gtarabarEmployee) {
                return [
                    'found' => false,
                    'source' => null,
                    'user' => null,
                    'message' => 'ع©ط§ط±ط¨ط±غŒ ط¨ط§ ط§غŒظ† ط´ظ…ط§ط±ظ‡ ظ…ظˆط¨ط§غŒظ„ ط¯ط± ط³غŒط³طھظ… غŒط§ظپطھ ظ†ط´ط¯.'
                ];
            }

            // ط¨ط±ط±ط³غŒ ع©ط§ط±ط¨ط± ط¨ط§ ط§غŒظ† personnel_code
            $existingUser = User::where('personnel_code', $gtarabarEmployee->PersonnelCode)->first();
            $email = trim((string) ($gtarabarEmployee->Email ?? ''));
            $email = $email === '' ? null : $email;
            if ($existingUser) {
                $existingUser->update([
                    'mobile' => $mobile,
                    'name' => $gtarabarEmployee->FullName,
                    'email' => $email ?: $existingUser->email,
                    'national_code' => $gtarabarEmployee->NationalID ?? $existingUser->national_code,
                ]);

                // ط§ط·ظ…غŒظ†ط§ظ† ط§ط² ط¯ط§ط´طھظ† Role ع©ط§ط±ظ…ظ†ط¯
                $this->ensureEmployeeRole($existingUser);

                return [
                    'found' => true,
                    'source' => 'gtarabar_updated',
                    'user' => $existingUser,
                    'message' => 'ط§ط·ظ„ط§ط¹ط§طھ ع©ط§ط±ط¨ط± ط¨ظ‡â€Œط±ظˆط²ط±ط³ط§ظ†غŒ ط´ط¯.'
                ];
            }

            // ط§غŒط¬ط§ط¯ ع©ط§ط±ط¨ط± ط¬ط¯غŒط¯ ط¯ط± ط¯غŒطھط§ط¨غŒط³ ظ„ظˆع©ط§ظ„
            $newUser = $this->createUserFromGtarabar($gtarabarEmployee);

            // âœ… ط§ط®طھطµط§طµ ط®ظˆط¯ع©ط§ط± Role ع©ط§ط±ظ…ظ†ط¯
            $this->assignDefaultRole($newUser);

            return [
                'found' => true,
                'source' => 'gtarabar',
                'user' => $newUser,
                'message' => 'ع©ط§ط±ط¨ط± ط§ط² ط³غŒط³طھظ… ع¯ط³طھط±ط§ط¨ ظˆط§ط±ط¯ ط´ط¯.'
            ];

        } catch (\Exception $e) {
            Log::error('Error in findOrCreateUser: ' . $e->getMessage());
            return [
                'found' => false,
                'source' => null,
                'user' => null,
                'message' => 'ط®ط·ط§غŒغŒ ط¯ط± ظ¾ط±ط¯ط§ط²ط´ ط¯ط±ط®ظˆط§ط³طھ ط±ط® ط¯ط§ط¯.'
            ];
        }
    }

    /**
     * ط§ط®طھطµط§طµ Role ظ¾غŒط´â€Œظپط±ط¶ "employee" ط¨ظ‡ ع©ط§ط±ط¨ط± ط¬ط¯غŒط¯
     */
    private function assignDefaultRole(User $user): void
    {
        $employeeRole = Role::where('name', 'ظ¾ط±ط³ظ†ظ„')->first();

        if ($employeeRole && !$user->hasRole('ظ¾ط±ط³ظ†ظ„')) {
            $user->assignRole($employeeRole);
            Log::info("Role 'employee' assigned to user: {$user->mobile}");
        }
    }

    /**
     * ط§ط·ظ…غŒظ†ط§ظ† ط§ط² ط§غŒظ†ع©ظ‡ ع©ط§ط±ط¨ط± Role ع©ط§ط±ظ…ظ†ط¯ ط±ط§ ط¯ط§ط±ط¯
     */
    private function ensureEmployeeRole(User $user): void
    {
        if (!$user->hasRole('ظ¾ط±ط³ظ†ظ„')) {
            $this->assignDefaultRole($user);
        }
    }

    /**
     * ط¬ط³طھط¬ظˆ ط¯ط± ط¯غŒطھط§ط¨غŒط³ ع¯ط³طھط±ط§ط¨ ط¨ط± ط§ط³ط§ط³ ط´ظ…ط§ط±ظ‡ ظ…ظˆط¨ط§غŒظ„
     */
    private function searchInGtarabar(string $mobile): ?object
    {
        try {
            return DB::connection('gtarabar')
                ->table('HCM3.Employee AS e')
                ->join('GNR3.Party AS p', 'p.PartyID', '=', 'e.PartyRef')
                ->where('p.Mobile', $mobile)
                ->select(
                    'e.EmployeeID',
                    'e.Code AS PersonnelCode',
                    'e.EmploymentNumber',
                    'p.FullName',
                    'p.NationalID',
                    'p.Mobile',
                    'p.Email'
                )
                ->first();
        } catch (\Exception $e) {
            Log::error('Error searching in Gtarabar: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * ط§غŒط¬ط§ط¯ ع©ط§ط±ط¨ط± ط¯ط± ط¯غŒطھط§ط¨غŒط³ ظ„ظˆع©ط§ظ„ ط§ط² ط§ط·ظ„ط§ط¹ط§طھ ع¯ط³طھط±ط§ط¨
     */
    private function createUserFromGtarabar(object $employee): User
    {
        $email = trim((string) ($employee->Email ?? ''));

        if ($email === '') {
            $email = null;
        }
        return User::create([
            'name' => $employee->FullName,
            'mobile' => $employee->Mobile,
            'email' => $email,
            'national_code' => $employee->NationalID ?? null,
            'personnel_code' => $employee->PersonnelCode,
            'password' => Hash::make(Str::random(16)),
        ]);
    }

    /**
     * ظ„ط§ع¯غŒظ† ع©ط§ط±ط¨ط±

    public function login(User $user, string $password): array
    {
        if (!Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'password' => ['ع©ظ„ظ…ظ‡ ط¹ط¨ظˆط± ط§ط´طھط¨ط§ظ‡ ط§ط³طھ.']
            ]);
        }

        $token = $user->createToken('erp_omrani_token')->plainTextToken;

        return [
            'user' => $user,
            'token' => $token
        ];
    } */
}
