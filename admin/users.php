<?php
// admin/users.php
require_once __DIR__ . '/header.php';

$message = '';
$messageType = 'success';

// Handle User Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'save_user') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $role = $_POST['role'] ?? 'cashier';
        $status = intval($_POST['status'] ?? 1);
        $password = $_POST['password'] ?? '';
        
        if (!empty($username) && !empty($name)) {
            try {
                if ($user_id > 0) {
                    if (!empty($password)) {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $db->prepare("UPDATE users SET username = ?, name = ?, role = ?, status = ?, password = ? WHERE id = ?");
                        $stmt->execute([$username, $name, $role, $status, $hash, $user_id]);
                    } else {
                        $stmt = $db->prepare("UPDATE users SET username = ?, name = ?, role = ?, status = ? WHERE id = ?");
                        $stmt->execute([$username, $name, $role, $status, $user_id]);
                    }
                    $message = "User '{$name}' updated successfully!";
                } else {
                    if (empty($password)) {
                        throw new Exception("Password is required for new users.");
                    }
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $db->prepare("INSERT INTO users (username, password, name, role, status) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$username, $hash, $name, $role, $status]);
                    $message = "User '{$name}' created successfully!";
                }
            } catch (Exception $e) {
                $message = "Error: " . $e->getMessage();
                $messageType = 'error';
            }
        } else {
            $message = "Please fill in all required fields.";
            $messageType = 'error';
        }
    }
    
    if ($_POST['action'] === 'toggle_status') {
        $user_id = intval($_POST['user_id'] ?? 0);
        $status = intval($_POST['status'] ?? 1);
        if ($user_id > 0) {
            if ($user_id === intval($_SESSION['user_id']) && $status === 0) {
                $message = "You cannot deactivate your own logged-in account!";
                $messageType = 'error';
            } else {
                try {
                    $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
                    $stmt->execute([$status, $user_id]);
                    $message = "User status updated successfully!";
                } catch (PDOException $e) {
                    $message = "Error: " . $e->getMessage();
                    $messageType = 'error';
                }
            }
        }
        }

    if ($_POST['action'] === 'delete_user' && $_SESSION['role'] === 'admin') {
        $user_id = intval($_POST['user_id'] ?? 0);
        if ($user_id > 0) {
            if ($user_id === intval($_SESSION['user_id'])) {
                $message = "You cannot delete your own logged-in account!";
                $messageType = 'error';
            } else {
                try {
                    $stmtShifts = $db->prepare("SELECT id FROM shifts WHERE user_id = ?");
                    $stmtShifts->execute([$user_id]);
                    $shiftIds = $stmtShifts->fetchAll(PDO::FETCH_COLUMN);

                    if (!empty($shiftIds)) {
                        $placeholders = implode(',', array_fill(0, count($shiftIds), '?'));
                        $db->prepare("DELETE FROM order_items WHERE order_id IN (SELECT id FROM orders WHERE shift_id IN ($placeholders))")->execute($shiftIds);
                        $db->prepare("DELETE FROM orders WHERE shift_id IN ($placeholders)")->execute($shiftIds);
                        $db->prepare("DELETE FROM shifts WHERE id IN ($placeholders)")->execute($shiftIds);
                    }

                    $stmt = $db->prepare("DELETE FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $message = "User deleted successfully!";
                } catch (PDOException $e) {
                    $message = "Error: " . $e->getMessage();
                    $messageType = 'error';
                }
            }
        }
    }
}

// Fetch all users
$users = $db->query("SELECT * FROM users ORDER BY role ASC, name ASC")->fetchAll();
?>

<!-- Section Header -->
<div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 mb-8">
    <div>
        <h1 class="text-2xl font-bold tracking-tight text-stone-900 font-heading">User Management</h1>
        <p class="text-sm text-stone-500 mt-1">Configure staff cashier profiles and owner administrative accounts.</p>
    </div>
    <button class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium text-sm py-2.5 px-5 rounded-xl shadow-lg shadow-espresso-700/10 transition-all flex items-center gap-2 transform hover:-translate-y-0.5" 
            onclick="openUserModal()">
        <iconify-icon icon="lucide:user-plus"></iconify-icon>
        <span>Add New User</span>
    </button>
</div>

<!-- Table Card -->
<div class="bg-white border border-stone-250/50 rounded-2xl shadow-sm overflow-hidden">
    <div class="px-6 py-5 border-b border-stone-150/80 flex items-center gap-2">
        <iconify-icon icon="lucide:shield-check" class="text-xl text-espresso-500"></iconify-icon>
        <h4 class="font-heading text-lg font-bold text-stone-850">System Accounts</h4>
    </div>
    
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-stone-50 text-stone-500 text-xs font-semibold uppercase border-b border-stone-100">
                    <th class="px-6 py-4">Employee Name</th>
                    <th class="px-6 py-4">Username</th>
                    <th class="px-6 py-4">System Role</th>
                    <th class="px-6 py-4">Status</th>
                    <th class="px-6 py-4">Created Date</th>
                    <th class="px-6 py-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                <?php foreach ($users as $user): ?>
                    <tr class="hover:bg-stone-50/50 transition-colors">
                        <td class="px-6 py-4">
                            <span class="font-semibold text-stone-800 text-sm block"><?php echo htmlspecialchars($user['name']); ?></span>
                        </td>
                        <td class="px-6 py-4">
                            <code class="text-xs text-stone-600 bg-stone-100 px-2 py-1 rounded font-mono"><?php echo htmlspecialchars($user['username']); ?></code>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($user['role'] === 'admin'): ?>
                                <span class="inline-flex items-center gap-1 bg-espresso-50 text-espresso-700 text-xs font-semibold px-2.5 py-1 rounded-full border border-espresso-200">
                                    Admin / Owner
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 bg-stone-100 text-stone-600 text-xs font-semibold px-2.5 py-1 rounded-full border border-stone-200">
                                    Cashier
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4">
                            <?php if ($user['status'] == 1): ?>
                                <span class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-700 text-xs font-semibold px-2 py-0.5 rounded-full border border-emerald-100">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Active
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1 bg-stone-100 text-stone-400 text-xs font-semibold px-2 py-0.5 rounded-full border border-stone-200">
                                    <span class="w-1.5 h-1.5 rounded-full bg-stone-400"></span> Blocked
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="px-6 py-4 text-stone-550 text-sm">
                            <?php echo date('Y-m-d', strtotime($user['created_at'])); ?>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <div class="inline-flex gap-2">
                                <button class="bg-stone-100 hover:bg-stone-200 text-stone-700 text-xs font-medium py-1.5 px-3 rounded-lg border border-stone-200 transition-all"
                                        onclick='editUser(<?php echo json_encode([
                                            'id' => $user['id'],
                                            'username' => $user['username'],
                                            'name' => $user['name'],
                                            'role' => $user['role'],
                                            'status' => $user['status']
                                        ]); ?>)'>
                                    Edit
                                </button>
                                
                                <?php if ($user['id'] !== $_SESSION['user_id']): ?>
                                    <button class="text-xs font-medium py-1.5 px-3 rounded-lg border transition-all <?php echo $user['status'] == 1 ? 'bg-red-50 text-red-650 border-red-200 hover:bg-red-100' : 'bg-emerald-50 text-emerald-600 border-emerald-250 hover:bg-emerald-100'; ?>"
                                            onclick="confirmToggleStatus(<?php echo $user['id']; ?>, '<?php echo addslashes($user['name']); ?>', <?php echo $user['status'] == 1 ? 0 : 1; ?>)">
                                        <?php echo $user['status'] == 1 ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                    <?php if ($_SESSION['role'] === 'admin'): ?>
                                        <button class="text-xs font-medium py-1.5 px-3 rounded-lg border border-red-200 bg-red-50 text-red-650 hover:bg-red-100 transition-all"
                                                onclick="deleteUser(<?php echo $user['id']; ?>)">
                                            Delete
                                        </button>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Forms programmatically triggered by sweetalert -->
<form id="toggle-user-form" action="users.php" method="POST" class="hidden">
    <input type="hidden" name="action" value="toggle_status">
    <input type="hidden" name="user_id" id="toggle-user-id">
    <input type="hidden" name="status" id="toggle-user-status">
</form>
<form id="delete-user-form" action="users.php" method="POST" class="hidden">
    <input type="hidden" name="action" value="delete_user">
    <input type="hidden" name="user_id" id="delete-user-id">
</form>

<!-- Add/Edit User Modal Overlay -->
<div class="fixed inset-0 bg-stone-950/60 backdrop-blur-sm z-50 flex items-center justify-center hidden opacity-0 transition-all duration-300" id="user-modal-container">
    <div class="bg-white w-full max-w-md rounded-3xl border border-stone-200 shadow-2xl overflow-hidden transform scale-95 transition-all duration-300" id="user-modal-card">
        <!-- Modal Header -->
        <div class="px-6 py-5 border-b border-stone-100 flex items-center justify-between">
            <h3 class="font-heading text-lg font-bold text-stone-900" id="modal-title">Add New User</h3>
            <button class="text-stone-400 hover:text-stone-600 text-xl focus:outline-none" onclick="closeUserModal()">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>
        
        <form action="users.php" method="POST" class="space-y-4">
            <div class="p-6 space-y-4">
                <input type="hidden" name="action" value="save_user">
                <input type="hidden" name="user_id" id="form-user-id" value="0">
                
                <!-- Display Name -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Display Name</label>
                    <input type="text" name="name" id="form-name" placeholder="e.g. John Smith" required
                           class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                </div>

                <!-- Username -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Username (Login credential)</label>
                    <input type="text" name="username" id="form-username" placeholder="e.g. johnsmith" required autocomplete="username"
                           class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                </div>

                <!-- Role -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">System Authorization Role</label>
                    <select name="role" id="form-role" required
                            class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        <option value="cashier">Cashier (POS Register access only)</option>
                        <option value="admin">Admin / Owner (POS & Backend dashboard access)</option>
                    </select>
                </div>

                <!-- Password -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide" id="pass-label">Password</label>
                    <input type="password" name="password" id="form-password" placeholder="••••••••" autocomplete="new-password"
                           class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                    <small class="text-[10px] text-stone-400 leading-normal block" id="pass-help">For new accounts, password is mandatory. If editing an existing account, leave this field empty to keep the password unchanged.</small>
                </div>

                <!-- Status -->
                <div class="space-y-1.5">
                    <label class="text-xs font-semibold text-stone-400 uppercase tracking-wide">Status</label>
                    <select name="status" id="form-status"
                            class="w-full bg-stone-50 border border-stone-200 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/20 text-stone-800 rounded-xl px-4 py-2.5 text-sm transition-all outline-none">
                        <option value="1">Active</option>
                        <option value="0">Disabled (Deactivate account)</option>
                    </select>
                </div>
            </div>
            
            <!-- Modal Footer -->
            <div class="px-6 py-4 bg-stone-50 border-t border-stone-100 flex justify-end gap-3">
                <button type="button" class="bg-white hover:bg-stone-100 text-stone-500 font-medium py-2 px-4 border border-stone-200 rounded-xl text-sm transition-all" onclick="closeUserModal()">
                    Cancel
                </button>
                <button type="submit" class="bg-espresso-700 hover:bg-espresso-600 text-white font-medium py-2 px-6 rounded-xl text-sm transition-all shadow-lg shadow-espresso-700/10">
                    Save Account
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openUserModal() {
    $('#modal-title').text('Add New Account');
    $('#form-user-id').val(0);
    $('#form-name').val('');
    $('#form-username').val('');
    $('#form-role').val('cashier');
    $('#form-password').val('');
    $('#form-password').prop('required', true);
    $('#form-status').val(1);
    
    // Animate open
    $('#user-modal-container').removeClass('hidden').addClass('flex');
    setTimeout(function() {
        $('#user-modal-container').removeClass('opacity-0').addClass('opacity-100');
        $('#user-modal-card').removeClass('scale-95').addClass('scale-100');
    }, 50);
}

function closeUserModal() {
    $('#user-modal-card').removeClass('scale-100').addClass('scale-95');
    $('#user-modal-container').removeClass('opacity-100').addClass('opacity-0');
    setTimeout(function() {
        $('#user-modal-container').addClass('hidden').removeClass('flex');
    }, 300);
}

function editUser(user) {
    $('#modal-title').text('Edit Staff Member');
    $('#form-user-id').val(user.id);
    $('#form-name').val(user.name);
    $('#form-username').val(user.username);
    $('#form-role').val(user.role);
    $('#form-password').val('');
    $('#form-password').prop('required', false);
    $('#form-status').val(user.status);
    
    // Animate open
    $('#user-modal-container').removeClass('hidden').addClass('flex');
    setTimeout(function() {
        $('#user-modal-container').removeClass('opacity-0').addClass('opacity-100');
        $('#user-modal-card').removeClass('scale-95').addClass('scale-100');
    }, 50);
}

function confirmToggleStatus(userId, name, status) {
    const actionText = (status === 1) ? 'Activate' : 'Deactivate';
    const confirmBtnColor = (status === 1) ? '#406f4b' : '#ab6c4a';
    
    Swal.fire({
        title: `${actionText} user account?`,
        text: `Are you sure you want to ${actionText.toLowerCase()} user "${name}"?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: confirmBtnColor,
        cancelButtonColor: '#78716c',
        confirmButtonText: `Yes, ${actionText}`,
        background: '#1c1917',
        color: '#f5f5f4'
    }).then((result) => {
        if (result.isConfirmed) {
            $('#toggle-user-id').val(userId);
            $('#toggle-user-status').val(status);
            $('#toggle-user-form').submit();
        }
    });
}

function deleteUser(userId) {
    $('#delete-user-id').val(userId);
    $('#delete-user-form').submit();
}

</script>

<?php if (!empty($message)): ?>
    <script>
        $(document).ready(function() {
            showToast("<?php echo addslashes($message); ?>", "<?php echo $messageType; ?>");
        });
    </script>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>
