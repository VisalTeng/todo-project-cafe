<?php
// admin/header.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ensure logged in and role is admin
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../pos.php");
    exit;
}

// Get store settings
require_once dirname(__DIR__) . '/config/database.php';
try {
    $stmtStoreName = $db->prepare("SELECT value FROM settings WHERE key = 'store_name' LIMIT 1");
    $stmtStoreName->execute();
    $storeName = $stmtStoreName->fetchColumn() ?: 'The Sal Cafe';
    
    $stmtCurrency = $db->prepare("SELECT value FROM settings WHERE key = 'currency_symbol' LIMIT 1");
    $stmtCurrency->execute();
    $currencySymbol = $stmtCurrency->fetchColumn() ?: '$';
} catch (PDOException $e) {
    $storeName = 'The Sal Cafe';
    $currencySymbol = '$';
}

function isActivePage($pageName) {
    $currentPage = basename($_SERVER['PHP_SELF']);
    return $currentPage === $pageName ? 'bg-espresso-700/60 text-white' : 'text-stone-400 hover:bg-stone-800/40 hover:text-white';
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-stone-50 text-stone-900">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($storeName); ?> - Admin Backend</title>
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
                        },
                        matcha: {
                            50: '#f5f7f5',
                            100: '#ebefea',
                            200: '#cedad0',
                            300: '#b2c4b5',
                            400: '#799a80',
                            500: '#406f4b',
                            600: '#3a6443',
                            700: '#305338',
                            800: '#26432d',
                            900: '#1f3624',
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
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <!-- Styles -->
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="h-full flex overflow-hidden">

    <!-- Admin Grid Layout -->
    <div class="flex h-full w-full overflow-hidden">
        
        <!-- Sidebar -->
        <aside class="hidden md:flex flex-col w-64 bg-stone-950 text-white border-r border-stone-900 flex-shrink-0 z-20">
            <div class="px-6 py-6 border-b border-stone-900">
                <a href="dashboard.php" class="flex items-center gap-2">
                    <iconify-icon icon="lucide:coffee" class="text-2xl text-espresso-400"></iconify-icon>
                    <span class="font-heading text-lg font-semibold tracking-wide truncate"><?php echo htmlspecialchars($storeName); ?></span>
                </a>
            </div>
            
            <!-- Sidebar Navigation Links -->
            <nav class="flex-1 px-4 py-6 space-y-1.5 overflow-y-auto">
                <a href="dashboard.php" class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo isActivePage('dashboard.php'); ?>">
                    <iconify-icon icon="lucide:layout-dashboard" class="text-lg"></iconify-icon>
                    <span>Dashboard</span>
                </a>
                
                <a href="menu.php" class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo isActivePage('menu.php'); ?>">
                    <iconify-icon icon="lucide:book-open" class="text-lg"></iconify-icon>
                    <span>Menu Setup</span>
                </a>
                
                <a href="inventory.php" class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo isActivePage('inventory.php'); ?>">
                    <iconify-icon icon="lucide:boxes" class="text-lg"></iconify-icon>
                    <span>Inventory</span>
                </a>
                
                <a href="users.php" class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo isActivePage('users.php'); ?>">
                    <iconify-icon icon="lucide:users" class="text-lg"></iconify-icon>
                    <span>User Setup</span>
                </a>
                
                <a href="settings.php" class="flex items-center gap-3 px-4 py-3 rounded-xl text-sm font-medium transition-all <?php echo isActivePage('settings.php'); ?>">
                    <iconify-icon icon="lucide:settings" class="text-lg"></iconify-icon>
                    <span>Settings</span>
                </a>
            </nav>
            
            <!-- Sidebar Footer profile info -->
            <div class="p-4 border-t border-stone-900 bg-stone-950/80">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-9 h-9 rounded-full bg-espresso-700 flex items-center justify-center text-sm font-bold text-white shadow-md shadow-espresso-950/20">
                        <?php echo strtoupper(substr($_SESSION['name'], 0, 1)); ?>
                    </div>
                    <div class="overflow-hidden">
                        <span class="block text-xs font-semibold text-white truncate"><?php echo htmlspecialchars($_SESSION['name']); ?></span>
                        <span class="block text-[10px] text-stone-500 uppercase tracking-wider">Owner / Admin</span>
                    </div>
                </div>
                
                <div class="grid grid-cols-2 gap-2">
                    <a href="../pos.php" class="flex items-center justify-center gap-1.5 bg-stone-900 hover:bg-stone-850 text-stone-300 text-xs py-2 px-3 rounded-lg border border-stone-800 transition-all font-medium">
                        <iconify-icon icon="lucide:monitor" class="text-xs"></iconify-icon>
                        <span>POS</span>
                    </a>
                    <a href="../logout.php" class="flex items-center justify-center gap-1.5 bg-red-950/30 hover:bg-red-950/50 text-red-400 text-xs py-2 px-3 rounded-lg border border-red-950/50 transition-all font-medium">
                        <iconify-icon icon="lucide:log-out" class="text-xs"></iconify-icon>
                        <span>Sign Out</span>
                    </a>
                </div>
            </div>
        </aside>

        <!-- Main content area wrapper -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Top bar -->
            <header class="h-16 bg-white border-b border-stone-200 flex items-center justify-between px-6 flex-shrink-0 z-10">
                <div class="flex items-center gap-4">
                    <button class="md:hidden text-stone-600 text-2xl focus:outline-none">
                        <iconify-icon icon="lucide:menu"></iconify-icon>
                    </button>
                    <h2 class="text-lg font-semibold text-stone-800 tracking-wide font-heading">Backend Administration</h2>
                </div>
                <div class="flex items-center gap-4">
                    <span class="inline-flex items-center gap-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-semibold px-2.5 py-1 rounded-full">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        Active Shift Sync
                    </span>
                </div>
            </header>
            
            <!-- Page Contents Container scrollable -->
            <main class="flex-1 overflow-y-auto bg-stone-50 p-6 md:p-8">
