<?php

namespace AISRestro\Modules;

use AISRestro\Core\Request;
use AISRestro\Core\Response;
use AISRestro\Core\Database;
use AISRestro\Core\Auth;
use AISRestro\Core\UUID;
use AISRestro\Core\Validator;
use AISRestro\Core\FeatureFlags;

class StaffController
{
    private function resolvePlanLimits(string|int $restaurantId): array
    {
        $sub = Database::fetchOne(
            "SELECT COALESCE(s.plan_id, s.subscription_plan_id) AS plan_id,
                    p.name AS plan_name,
                    p.max_staff AS max_staff
             FROM subscriptions s
             JOIN subscription_plans p ON (p.id = s.subscription_plan_id OR p.id = s.plan_id)
             WHERE s.restaurant_id = :restro
               AND UPPER(COALESCE(s.status, '')) IN ('ACTIVE', 'TRIAL')
               AND (s.expires_at IS NULL OR s.expires_at >= NOW())
             ORDER BY COALESCE(s.expires_at, s.ends_at) DESC, s.id DESC
             LIMIT 1",
            ['restro' => $restaurantId]
        );

        $planId   = (string)($sub['plan_id'] ?? 'PLAN-FREE');
        $planName = (string)($sub['plan_name'] ?? 'Starter Plan');
        $maxStaff = isset($sub['max_staff']) ? max(1, (int)$sub['max_staff']) : 1;

        return [
            'plan_id'   => $planId,
            'plan_name' => $planName,
            'max_staff' => $maxStaff,
        ];
    }

    /**
     * GET /staff
     */
    public function index(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');
        $planInfo = $this->resolvePlanLimits($restaurantId);

        $rows = Database::fetchAll(
            "SELECT rm.id, rm.user_id, rm.role, rm.status, rm.is_active, rm.created_at,
                    u.name, u.email, u.phone
             FROM restaurant_memberships rm
             JOIN users u ON u.id = rm.user_id
             WHERE rm.restaurant_id = :restro AND COALESCE(rm.is_active, 1) = 1
             ORDER BY CASE WHEN rm.role = 'RESTAURANT_OWNER' THEN 0 ELSE 1 END, rm.created_at ASC",
            ['restro' => $restaurantId]
        );

        $staff = array_map(function ($r) {
            return [
                'id'         => (string)$r['id'],
                'user_id'    => (int)$r['user_id'],
                'name'       => (string)$r['name'],
                'email'      => (string)($r['email'] ?? ''),
                'phone'      => (string)($r['phone'] ?? ''),
                'role'       => (string)$r['role'],
                'status'     => strtoupper((string)($r['status'] ?? 'ACTIVE')),
                'is_owner'   => strtoupper((string)$r['role']) === 'RESTAURANT_OWNER',
                'created_at' => (string)($r['created_at'] ?? ''),
            ];
        }, $rows);

        Response::success([
            'plan_id'    => $planInfo['plan_id'],
            'plan_name'  => $planInfo['plan_name'],
            'max_staff'  => $planInfo['max_staff'],
            'used_staff' => count($staff),
            'staff'      => $staff,
        ], 'Staff list retrieved');
    }

    /**
     * POST /staff
     */
    public function store(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'manage_staff');
        if (strtolower((string)$request->getAttribute('role')) !== 'owner') {
            Response::error('Only the restaurant owner can add staff members.', 403);
            return;
        }
        $restaurantId = $request->getAttribute('restaurant_id');
        $branchId = $request->getAttribute('branch_id');
        $input = $request->input();

        $validator = Validator::make($input, [
            'name'     => 'required|min:2',
            'email'    => 'required|email',
            'password' => 'required|min:6',
            'role'     => 'required',
        ]);

        if ($validator->fails()) {
            Response::error('Please fill name, valid email, role and password (min 6 chars)', 422, $validator->errors());
            return;
        }

        $planInfo = $this->resolvePlanLimits($restaurantId);
        $countRow = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM restaurant_memberships WHERE restaurant_id = :restro AND COALESCE(is_active, 1) = 1",
            ['restro' => $restaurantId]
        );
        $usedStaff = (int)($countRow['cnt'] ?? 0);

        if ($usedStaff >= $planInfo['max_staff']) {
            Response::error(
                "Staff/device limit reached for {$planInfo['plan_name']} (Max {$planInfo['max_staff']} logins). Upgrade your plan to add more staff.",
                403
            );
            return;
        }

        $name = trim((string)$input['name']);
        $email = trim((string)$input['email']);
        $phone = !empty($input['phone']) ? trim((string)$input['phone']) : null;
        $role = strtoupper(trim((string)$input['role']));
        if ($role === 'RESTAURANT_OWNER') {
            $role = 'MANAGER';
        }

        Database::beginTransaction();
        try {
            $existingUser = Database::fetchOne("SELECT id FROM users WHERE email = :email LIMIT 1", ['email' => $email]);
            if ($existingUser) {
                $userId = (int)$existingUser['id'];
                $alreadyMember = Database::fetchOne(
                    "SELECT id FROM restaurant_memberships WHERE user_id = :uid AND restaurant_id = :restro AND COALESCE(is_active, 1) = 1 LIMIT 1",
                    ['uid' => $userId, 'restro' => $restaurantId]
                );
                if ($alreadyMember) {
                    Database::rollBack();
                    Response::error('This staff email already has access to your restaurant', 422);
                    return;
                }
            } else {
                $hashedPassword = Auth::hashPassword((string)$input['password']);
                Database::execute(
                    "INSERT INTO users (name, email, phone, password, role, created_at, updated_at)
                     VALUES (:name, :email, :phone, :password, :role, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)",
                    [
                        'name'     => $name,
                        'email'    => $email,
                        'phone'    => $phone,
                        'password' => $hashedPassword,
                        'role'     => strtolower($role),
                    ]
                );
                $userId = (int)Database::lastInsertId();
            }

            $membershipId = UUID::v4();
            Database::execute(
                "INSERT INTO restaurant_memberships (id, user_id, restaurant_id, branch_id, role, status, is_active, created_at, updated_at)
                 VALUES (:id, :uid, :restro, :branch, :role, 'active', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)",
                [
                    'id'     => $membershipId,
                    'uid'    => $userId,
                    'restro' => $restaurantId,
                    'branch' => $branchId,
                    'role'   => $role,
                ]
            );

            Database::commit();
            Response::success([
                'id'       => $membershipId,
                'user_id'  => $userId,
                'name'     => $name,
                'email'    => $email,
                'phone'    => $phone ?? '',
                'role'     => $role,
                'status'   => 'ACTIVE',
                'is_owner' => false,
            ], 'Staff access created successfully', 201);
        } catch (\Throwable $e) {
            Database::rollBack();
            error_log("[Staff Store Error] " . $e->getMessage());
            Response::error('Failed to add staff member. Please try again.', 500);
        }
    }

    /**
     * DELETE /staff/{id}
     */
    public function destroy(Request $request): void
    {
        if (strtolower((string)$request->getAttribute('role')) !== 'owner') {
            Response::error('Only the restaurant owner can remove staff members.', 403);
            return;
        }
        $restaurantId = $request->getAttribute('restaurant_id');
        $id = $request->param('id') ?: $request->query('id');

        if (empty($id)) {
            Response::error('Staff membership ID is required', 400);
            return;
        }

        $member = Database::fetchOne(
            "SELECT id, user_id, role FROM restaurant_memberships WHERE id = :id AND restaurant_id = :restro LIMIT 1",
            ['id' => $id, 'restro' => $restaurantId]
        );

        if (!$member) {
            Response::notFound('Staff member not found');
            return;
        }

        if (strtoupper((string)$member['role']) === 'RESTAURANT_OWNER') {
            Response::error('Owner account cannot be removed', 403);
            return;
        }

        Database::execute(
            "UPDATE restaurant_memberships SET is_active = 0, status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE id = :id AND restaurant_id = :restro",
            ['id' => $id, 'restro' => $restaurantId]
        );

        // Revoke active bearer tokens if user has no remaining active memberships
        if (!empty($member['user_id'])) {
            $otherActive = Database::fetchOne(
                "SELECT id FROM restaurant_memberships WHERE user_id = :uid AND COALESCE(is_active, 1) = 1 LIMIT 1",
                ['uid' => $member['user_id']]
            );
            if (!$otherActive) {
                Database::execute(
                    "DELETE FROM personal_access_tokens WHERE tokenable_id = :uid",
                    ['uid' => $member['user_id']]
                );
            }
        }

        Response::success(['id' => $id], 'Staff access revoked');
    }

    /**
     * GET /staff-directory
     * List all restaurant staff directory records (Name, Mobile, Salary, Details)
     */
    public function listDirectory(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');

        try {
            $rows = Database::fetchAll(
                "SELECT id, restaurant_id, branch_id, name, mobile_number, designation,
                        monthly_salary, joining_date, address, notes, is_active, created_at
                 FROM restaurant_staff_records
                 WHERE restaurant_id = :restro AND COALESCE(is_active, 1) = 1
                 ORDER BY created_at DESC, name ASC",
                ['restro' => $restaurantId]
            );

            $data = array_map(function ($r) {
                return [
                    'id'             => (string)$r['id'],
                    'name'           => (string)$r['name'],
                    'mobile_number'  => (string)$r['mobile_number'],
                    'designation'    => (string)($r['designation'] ?? 'Staff'),
                    'monthly_salary' => (float)($r['monthly_salary'] ?? 0),
                    'joining_date'   => (string)($r['joining_date'] ?? ''),
                    'address'        => (string)($r['address'] ?? ''),
                    'notes'          => (string)($r['notes'] ?? ''),
                    'created_at'     => (string)($r['created_at'] ?? ''),
                ];
            }, $rows);

            Response::success($data, 'Staff directory retrieved successfully');
        } catch (\Exception $e) {
            Response::error('Failed to load staff directory: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /staff-directory
     * Create or update a staff directory record
     */
    public function saveDirectoryMember(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');
        $branchId     = $request->getAttribute('branch_id');
        $input        = $request->input();

        $validator = Validator::make($input, [
            'name'          => 'required|min:2',
            'mobile_number' => 'required|min:6',
        ]);

        if ($validator->fails()) {
            Response::error('Please enter valid staff name and mobile number', 422, $validator->errors());
            return;
        }

        $id            = !empty($input['id']) ? trim((string)$input['id']) : null;
        $name          = trim((string)$input['name']);
        $mobile        = trim((string)$input['mobile_number']);
        $designation   = !empty($input['designation']) ? trim((string)$input['designation']) : 'Staff';
        $monthlySalary = isset($input['monthly_salary']) && is_numeric($input['monthly_salary']) ? (float)$input['monthly_salary'] : 0.0;
        $joiningDate   = !empty($input['joining_date']) ? trim((string)$input['joining_date']) : null;
        $address       = !empty($input['address']) ? trim((string)$input['address']) : null;
        $notes         = !empty($input['notes']) ? trim((string)$input['notes']) : null;

        try {
            if ($id !== null) {
                $existing = Database::fetchOne(
                    "SELECT id FROM restaurant_staff_records WHERE id = :id AND restaurant_id = :restro LIMIT 1",
                    ['id' => $id, 'restro' => $restaurantId]
                );
                if ($existing) {
                    Database::execute(
                        "UPDATE restaurant_staff_records
                         SET name = :name,
                             mobile_number = :mobile,
                             designation = :desig,
                             monthly_salary = :salary,
                             joining_date = :jdate,
                             address = :addr,
                             notes = :notes,
                             updated_at = CURRENT_TIMESTAMP
                         WHERE id = :id AND restaurant_id = :restro",
                        [
                            'name'   => $name,
                            'mobile' => $mobile,
                            'desig'  => $designation,
                            'salary' => $monthlySalary,
                            'jdate'  => $joiningDate,
                            'addr'   => $address,
                            'notes'  => $notes,
                            'id'     => $id,
                            'restro' => $restaurantId,
                        ]
                    );

                    Response::success([
                        'id'             => $id,
                        'name'           => $name,
                        'mobile_number'  => $mobile,
                        'designation'    => $designation,
                        'monthly_salary' => $monthlySalary,
                        'joining_date'   => $joiningDate ?: '',
                        'address'        => $address ?: '',
                        'notes'          => $notes ?: '',
                    ], 'Staff details updated');
                    return;
                }
            }

            $newId = 'STF-' . strtoupper(substr(UUID::v4(), 0, 8));
            Database::execute(
                "INSERT INTO restaurant_staff_records (
                    id, restaurant_id, branch_id, name, mobile_number, designation,
                    monthly_salary, joining_date, address, notes, is_active, created_at, updated_at
                 ) VALUES (
                    :id, :restro, :branch, :name, :mobile, :desig,
                    :salary, :jdate, :addr, :notes, 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
                 )",
                [
                    'id'     => $newId,
                    'restro' => $restaurantId,
                    'branch' => $branchId,
                    'name'   => $name,
                    'mobile' => $mobile,
                    'desig'  => $designation,
                    'salary' => $monthlySalary,
                    'jdate'  => $joiningDate,
                    'addr'   => $address,
                    'notes'  => $notes,
                ]
            );

            Response::success([
                'id'             => $newId,
                'name'           => $name,
                'mobile_number'  => $mobile,
                'designation'    => $designation,
                'monthly_salary' => $monthlySalary,
                'joining_date'   => $joiningDate ?: '',
                'address'        => $address ?: '',
                'notes'          => $notes ?: '',
            ], 'Staff member saved', 201);
        } catch (\Exception $e) {
            Response::error('Failed to save staff member: ' . $e->getMessage(), 500);
        }
    }

    /**
     * DELETE /staff-directory/{id}
     */
    public function deleteDirectoryMember(Request $request): void
    {
        $restaurantId = $request->getAttribute('restaurant_id');
        $id = $request->param('id') ?: $request->query('id');

        if (empty($id)) {
            Response::error('Staff ID is required', 400);
            return;
        }

        try {
            Database::execute(
                "UPDATE restaurant_staff_records SET is_active = 0, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND restaurant_id = :restro",
                ['id' => $id, 'restro' => $restaurantId]
            );
            Response::success(['id' => $id], 'Staff member removed');
        } catch (\Exception $e) {
            Response::error('Failed to remove staff member: ' . $e->getMessage(), 500);
        }
    }

    private function ensureAttendanceTables(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;

        try {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS staff_attendance (
                    id VARCHAR(64) PRIMARY KEY,
                    restaurant_id VARCHAR(64) NOT NULL,
                    staff_id VARCHAR(64) NOT NULL,
                    attendance_date DATE NOT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'PRESENT',
                    note VARCHAR(255) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_staff_att_day (restaurant_id, staff_id, attendance_date),
                    INDEX idx_staff_att_restro_date (restaurant_id, attendance_date)
                )"
            );
            Database::execute(
                "CREATE TABLE IF NOT EXISTS staff_salary_advances (
                    id VARCHAR(64) PRIMARY KEY,
                    restaurant_id VARCHAR(64) NOT NULL,
                    staff_id VARCHAR(64) NOT NULL,
                    staff_name VARCHAR(150) NOT NULL,
                    entry_date DATE NOT NULL,
                    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                    entry_type VARCHAR(20) NOT NULL DEFAULT 'ADVANCE',
                    note VARCHAR(255) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_staff_adv_restro_date (restaurant_id, entry_date)
                )"
            );
        } catch (\Throwable $e) {
            error_log('[StaffController::ensureAttendanceTables] ' . $e->getMessage());
        }
    }

    /**
     * GET /staff-attendance?date=YYYY-MM-DD
     */
    public function getAttendance(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'staff_attendance');
        $this->ensureAttendanceTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $date = trim((string)($request->query('date') ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $staffRows = Database::fetchAll(
            "SELECT id, name, designation, monthly_salary
             FROM restaurant_staff_records
             WHERE restaurant_id = :restro AND COALESCE(is_active, 1) = 1
             ORDER BY name ASC",
            ['restro' => $restaurantId]
        );

        $attRows = Database::fetchAll(
            "SELECT staff_id, status, COALESCE(note, '') AS note
             FROM staff_attendance
             WHERE restaurant_id = :restro AND attendance_date = :dt",
            ['restro' => $restaurantId, 'dt' => $date]
        );
        $attMap = [];
        foreach ($attRows as $ar) {
            $attMap[(string)$ar['staff_id']] = [
                'status' => strtoupper((string)$ar['status']),
                'note'   => (string)$ar['note'],
            ];
        }

        $data = array_map(function ($s) use ($attMap, $date) {
            $sid = (string)$s['id'];
            $att = $attMap[$sid] ?? null;
            return [
                'staff_id'        => $sid,
                'staff_name'      => (string)$s['name'],
                'designation'     => (string)$s['designation'],
                'monthly_salary'  => (float)$s['monthly_salary'],
                'attendance_date' => $date,
                'status'          => $att ? $att['status'] : 'UNMARKED',
                'note'            => $att ? $att['note'] : '',
            ];
        }, $staffRows);

        Response::success($data, 'Daily attendance retrieved');
    }

    /**
     * POST /staff-attendance
     * Supports single { staff_id, attendance_date, status, note } or bulk { attendance_date, records: [...] }
     */
    public function saveAttendance(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'staff_attendance');
        $this->ensureAttendanceTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $input = $request->input();

        $defaultDate = trim((string)($input['attendance_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $defaultDate)) {
            $defaultDate = date('Y-m-d');
        }

        $records = [];
        if (!empty($input['records']) && is_array($input['records'])) {
            $records = $input['records'];
        } elseif (!empty($input['staff_id'])) {
            $records = [$input];
        }

        if (empty($records)) {
            Response::error('No attendance records provided', 422);
            return;
        }

        $validStatuses = ['PRESENT', 'HALF_DAY', 'ABSENT', 'LEAVE'];
        $saved = 0;

        foreach ($records as $rec) {
            $staffId = trim((string)($rec['staff_id'] ?? ''));
            $status  = strtoupper(trim((string)($rec['status'] ?? 'PRESENT')));
            $date    = trim((string)($rec['attendance_date'] ?? $defaultDate));
            $note    = trim((string)($rec['note'] ?? ''));

            if ($staffId === '' || !in_array($status, $validStatuses, true)) {
                continue;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $date = $defaultDate;
            }

            $existing = Database::fetchOne(
                "SELECT id FROM staff_attendance WHERE restaurant_id = :restro AND staff_id = :sid AND attendance_date = :dt LIMIT 1",
                ['restro' => $restaurantId, 'sid' => $staffId, 'dt' => $date]
            );

            if ($existing) {
                Database::execute(
                    "UPDATE staff_attendance SET status = :st, note = :note, updated_at = CURRENT_TIMESTAMP WHERE id = :id",
                    ['st' => $status, 'note' => $note !== '' ? $note : null, 'id' => $existing['id']]
                );
            } else {
                Database::execute(
                    "INSERT INTO staff_attendance (id, restaurant_id, staff_id, attendance_date, status, note)
                     VALUES (:id, :restro, :sid, :dt, :st, :note)",
                    [
                        'id'     => 'ATT-' . strtoupper(substr(UUID::v4(), 0, 8)),
                        'restro' => $restaurantId,
                        'sid'    => $staffId,
                        'dt'     => $date,
                        'st'     => $status,
                        'note'   => $note !== '' ? $note : null,
                    ]
                );
            }
            $saved++;
        }

        Response::success(['saved_count' => $saved, 'date' => $defaultDate], 'Attendance saved successfully');
    }

    /**
     * GET /staff-advances?month=YYYY-MM&staff_id=...
     */
    public function listAdvances(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'staff_attendance');
        $this->ensureAttendanceTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $month   = trim((string)($request->query('month') ?? date('Y-m')));
        $staffId = trim((string)($request->query('staff_id') ?? ''));

        $sql = "SELECT id, staff_id, staff_name, entry_date, amount, entry_type, COALESCE(note, '') AS note, created_at
                FROM staff_salary_advances
                WHERE restaurant_id = :restro";
        $params = ['restro' => $restaurantId];

        if (preg_match('/^\d{4}-\d{2}$/', $month)) {
            $sql .= " AND entry_date LIKE :m";
            $params['m'] = $month . '%';
        }
        if ($staffId !== '') {
            $sql .= " AND staff_id = :sid";
            $params['sid'] = $staffId;
        }
        $sql .= " ORDER BY entry_date DESC, created_at DESC LIMIT 200";

        $rows = Database::fetchAll($sql, $params);
        $data = array_map(function ($r) {
            return [
                'id'         => (string)$r['id'],
                'staff_id'   => (string)$r['staff_id'],
                'staff_name' => (string)$r['staff_name'],
                'entry_date' => (string)$r['entry_date'],
                'amount'     => (float)$r['amount'],
                'entry_type' => (string)$r['entry_type'],
                'note'       => (string)$r['note'],
            ];
        }, $rows);

        Response::success($data, 'Staff advances retrieved');
    }

    /**
     * POST /staff-advances
     */
    public function storeAdvance(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'staff_attendance');
        $this->ensureAttendanceTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $input = $request->input();

        $staffId   = trim((string)($input['staff_id'] ?? ''));
        $amount    = (float)($input['amount'] ?? 0);
        $entryDate = trim((string)($input['entry_date'] ?? date('Y-m-d')));
        $entryType = strtoupper(trim((string)($input['entry_type'] ?? 'ADVANCE')));
        $note      = trim((string)($input['note'] ?? ''));

        if ($staffId === '' || $amount <= 0) {
            Response::error('Valid staff_id and amount > 0 are required', 422);
            return;
        }
        if (!in_array($entryType, ['ADVANCE', 'DEDUCTION'], true)) {
            $entryType = 'ADVANCE';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryDate)) {
            $entryDate = date('Y-m-d');
        }

        $staff = Database::fetchOne(
            "SELECT id, name FROM restaurant_staff_records WHERE id = :id AND restaurant_id = :restro LIMIT 1",
            ['id' => $staffId, 'restro' => $restaurantId]
        );
        if (!$staff) {
            Response::error('Staff member not found', 404);
            return;
        }

        // 15-second duplicate guard
        $recentDup = Database::fetchOne(
            "SELECT id, staff_id, staff_name, entry_date, amount, entry_type, COALESCE(note, '') AS note
             FROM staff_salary_advances
             WHERE restaurant_id = :restro AND staff_id = :sid AND ABS(amount - :amt) < 0.01
               AND entry_date = :dt AND created_at >= DATE_SUB(NOW(), INTERVAL 15 SECOND)
             ORDER BY created_at DESC LIMIT 1",
            ['restro' => $restaurantId, 'sid' => $staffId, 'amt' => $amount, 'dt' => $entryDate]
        );
        if ($recentDup) {
            Response::success($recentDup, 'Advance already recorded');
            return;
        }

        $id = 'ADV-' . strtoupper(substr(UUID::v4(), 0, 8));
        Database::execute(
            "INSERT INTO staff_salary_advances (id, restaurant_id, staff_id, staff_name, entry_date, amount, entry_type, note)
             VALUES (:id, :restro, :sid, :sname, :dt, :amt, :etype, :note)",
            [
                'id'     => $id,
                'restro' => $restaurantId,
                'sid'    => $staffId,
                'sname'  => (string)$staff['name'],
                'dt'     => $entryDate,
                'amt'    => $amount,
                'etype'  => $entryType,
                'note'   => $note !== '' ? $note : null,
            ]
        );

        Response::success([
            'id'         => $id,
            'staff_id'   => $staffId,
            'staff_name' => (string)$staff['name'],
            'entry_date' => $entryDate,
            'amount'     => $amount,
            'entry_type' => $entryType,
            'note'       => $note,
        ], 'Advance / deduction recorded', 201);
    }

    /**
     * DELETE /staff-advances/{id}
     */
    public function deleteAdvance(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'staff_attendance');
        $this->ensureAttendanceTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $id = trim((string)($request->param('id') ?: $request->query('id') ?: ''));

        if ($id === '') {
            Response::error('Advance ID is required', 400);
            return;
        }

        Database::execute(
            "DELETE FROM staff_salary_advances WHERE id = :id AND restaurant_id = :restro",
            ['id' => $id, 'restro' => $restaurantId]
        );

        Response::success(['deleted' => true], 'Advance entry deleted');
    }

    /**
     * GET /staff-salary?month=YYYY-MM
     * Calculates monthly earned salary from attendance minus advances/deductions.
     */
    public function monthlySalaryReport(Request $request): void
    {
        FeatureFlags::requireFeature($request, 'staff_attendance');
        $this->ensureAttendanceTables();
        $restaurantId = $request->getAttribute('restaurant_id');
        $month = trim((string)($request->query('month') ?? date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
            $month = date('Y-m');
        }

        [$yr, $mo] = explode('-', $month);
        $daysInMonth = cal_days_in_month(CAL_GREGORIAN, (int)$mo, (int)$yr);
        $monthPrefix = $month . '%';

        $staffRows = Database::fetchAll(
            "SELECT id, name, designation, monthly_salary
             FROM restaurant_staff_records
             WHERE restaurant_id = :restro AND COALESCE(is_active, 1) = 1
             ORDER BY name ASC",
            ['restro' => $restaurantId]
        );

        $attRows = Database::fetchAll(
            "SELECT staff_id,
                    SUM(CASE WHEN status = 'PRESENT' THEN 1 ELSE 0 END) AS present_days,
                    SUM(CASE WHEN status = 'HALF_DAY' THEN 1 ELSE 0 END) AS half_days,
                    SUM(CASE WHEN status = 'ABSENT' THEN 1 ELSE 0 END) AS absent_days,
                    SUM(CASE WHEN status = 'LEAVE' THEN 1 ELSE 0 END) AS leave_days
             FROM staff_attendance
             WHERE restaurant_id = :restro AND attendance_date LIKE :m
             GROUP BY staff_id",
            ['restro' => $restaurantId, 'm' => $monthPrefix]
        );
        $attByStaff = [];
        foreach ($attRows as $ar) {
            $attByStaff[(string)$ar['staff_id']] = $ar;
        }

        $advRows = Database::fetchAll(
            "SELECT staff_id, COALESCE(SUM(amount), 0) AS total_advances
             FROM staff_salary_advances
             WHERE restaurant_id = :restro AND entry_date LIKE :m
             GROUP BY staff_id",
            ['restro' => $restaurantId, 'm' => $monthPrefix]
        );
        $advByStaff = [];
        foreach ($advRows as $ad) {
            $advByStaff[(string)$ad['staff_id']] = (float)$ad['total_advances'];
        }

        $result = [];
        foreach ($staffRows as $s) {
            $sid = (string)$s['id'];
            $baseSalary = (float)$s['monthly_salary'];
            $att = $attByStaff[$sid] ?? null;

            $presentDays = $att ? (int)$att['present_days'] : 0;
            $halfDays    = $att ? (int)$att['half_days'] : 0;
            $absentDays  = $att ? (int)$att['absent_days'] : 0;
            $leaveDays   = $att ? (int)$att['leave_days'] : 0;

            $perDay = $daysInMonth > 0 ? ($baseSalary / $daysInMonth) : 0.0;
            $payableDays = $presentDays + (0.5 * $halfDays) + $leaveDays;
            $earnedSalary = round($payableDays * $perDay, 2);
            $totalAdvances = round($advByStaff[$sid] ?? 0.0, 2);
            $netPayable = round(max(0.0, $earnedSalary - $totalAdvances), 2);

            $result[] = [
                'staff_id'       => $sid,
                'staff_name'     => (string)$s['name'],
                'designation'    => (string)$s['designation'],
                'month'          => $month,
                'days_in_month'  => $daysInMonth,
                'monthly_salary' => $baseSalary,
                'present_days'   => $presentDays,
                'half_days'      => $halfDays,
                'absent_days'    => $absentDays,
                'leave_days'     => $leaveDays,
                'earned_salary'  => $earnedSalary,
                'total_advances' => $totalAdvances,
                'net_payable'    => $netPayable,
            ];
        }

        Response::success($result, 'Monthly salary report calculated');
    }
}
