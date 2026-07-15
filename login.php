<?php
// login.php

require_once __DIR__ . '/config/database.php';

session_start();

// Redirect if already logged in
if (isset($_SESSION['user_id'])) {
    header("Location: pos.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (!empty($username) && !empty($password)) {
        try {
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                if ($user['status'] == 1) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['name'] = $user['name'];
                    $_SESSION['role'] = $user['role'];
                    
                    header("Location: pos.php");
                    exit;
                } else {
                    $error = 'Your account has been deactivated. Contact the owner.';
                }
            } else {
                $error = 'Invalid username or password credentials.';
            }
        } catch (PDOException $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    } else {
        $error = 'Please enter both username and password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-stone-900">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>The Sal Cafe - Sign In</title>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        espresso: {
                            50: '#fcfaf9',
                            100: '#f7f2ef',
                            200: '#ebdcd3',
                            300: '#dfc6b8',
                            400: '#c59981',
                            500: '#ab6c4a',
                            600: '#9a6142',
                            700: '#805137',
                            800: '#66412c',
                            900: '#533524',
                            950: '#2d1c13',
                        }
                    }
                }
            }
        }
    </script>
    <!-- Iconify -->
    <script src="https://code.iconify.design/iconify-icon/1.0.7/iconify-icon.min.js"></script>
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <!-- Google Fonts -->
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="h-full flex items-center justify-center relative overflow-hidden bg-cover bg-center" style="background-image: linear-gradient(rgba(0,0,0,0.65), rgba(0,0,0,0.65)), url('https://images.unsplash.com/photo-1501339847302-ac426a4a7cbb?auto=format&fit=crop&q=80&w=1200');">

    <!-- Glowing Background Elements -->
    <div class="absolute w-[400px] h-[400px] rounded-full bg-espresso-500/10 blur-[120px] -top-20 -left-20 pointer-events-none"></div>
    <div class="absolute w-[400px] h-[400px] rounded-full bg-amber-500/10 blur-[120px] -bottom-20 -right-20 pointer-events-none"></div>

    <div class="w-full max-w-md p-6 relative z-10">
        <!-- Logo & Header -->
        <div class="text-center mb-8">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-espresso-950/80 border border-espresso-800/40 text-espresso-400 mb-4 shadow-xl shadow-black/30 backdrop-blur-md animate-bounce">
                <iconify-icon icon="lucide:coffee" class="text-3xl"></iconify-icon>
            </div>
            <h1 class="font-heading text-4xl font-bold tracking-tight text-white mb-2">The Sal Cafe</h1>
            <p class="text-espresso-200 text-sm font-light uppercase tracking-widest">POS & Café Management</p>
        </div>

        <!-- Glassmorphism Login Card -->
        <div class="bg-stone-900/80 border border-stone-800/50 rounded-3xl shadow-2xl p-8 backdrop-blur-xl">
            <form action="login.php" method="POST" class="space-y-6">
                <!-- Username -->
                <div class="space-y-2">
                    <label for="username" class="text-xs font-semibold uppercase tracking-wider text-stone-400 block">Username</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center text-stone-500">
                            <iconify-icon icon="lucide:user" class="text-lg"></iconify-icon>
                        </div>
                        <input type="text" id="username" name="username" required autocomplete="username"
                               class="w-full bg-stone-950/40 border border-stone-800 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/30 text-white rounded-xl pl-10 pr-4 py-3 text-sm placeholder-stone-600 transition-all outline-none"
                               placeholder="e.g. admin or cashier" autofocus>
                    </div>
                </div>

                <!-- Password -->
                <div class="space-y-2">
                    <label for="password" class="text-xs font-semibold uppercase tracking-wider text-stone-400 block">Password</label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center text-stone-500">
                            <iconify-icon icon="lucide:lock" class="text-lg"></iconify-icon>
                        </div>
                        <input type="password" id="password" name="password" required autocomplete="current-password"
                               class="w-full bg-stone-950/40 border border-stone-800 focus:border-espresso-500 focus:ring-1 focus:ring-espresso-500/30 text-white rounded-xl pl-10 pr-4 py-3 text-sm placeholder-stone-600 transition-all outline-none"
                               placeholder="••••••••">
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" 
                        class="w-full bg-gradient-to-r from-espresso-600 to-espresso-700 hover:from-espresso-500 hover:to-espresso-600 text-white font-medium py-3 px-4 rounded-xl shadow-lg shadow-espresso-950/40 transition-all transform hover:-translate-y-0.5 focus:outline-none focus:ring-2 focus:ring-espresso-500/40">
                    Sign In to Register
                </button>
            </form>
        </div>

        <!-- Credentials Helper footer -->
        <p class="text-center text-stone-500 text-xs mt-6 font-light">
            Default credentials: <code class="text-stone-400">admin</code> / <code class="text-stone-400">admin123</code> or <code class="text-stone-400">cashier</code> / <code class="text-stone-400">cashier123</code>
        </p>
    </div>

    <!-- Script to trigger SweetAlert for PHP login errors -->
    <?php if (!empty($error)): ?>
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Login Failed',
                text: '<?php echo addslashes($error); ?>',
                confirmButtonColor: '#805137',
                background: '#1c1917',
                color: '#f5f5f4'
            });
        </script>
    <?php endif; ?>

</body>
</html>
