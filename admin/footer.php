<?php
// admin/footer.php
?>
            </main>
        </div>
    </div>

    <!-- Alert / Toast handlers via SweetAlert2 -->
    <script>
        // Custom elegant SweetAlert2 toaster
        const Toast = Swal.mixin({
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
            background: '#1c1917',
            color: '#f5f5f4',
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer)
                toast.addEventListener('mouseleave', Swal.resumeTimer)
            }
        });

        // Global function to trigger a toast
        function showToast(message, type = 'success') {
            Toast.fire({
                icon: type,
                title: message
            });
        }
    </script>
</body>
</html>
