<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '') | {{config('services.webenv.app_name')}}</title>
    @include('partials.style')
    @yield('style')
</head>

{{-- Shell Bootstrap 5.3.0. `sidebar-collapse` = sidebar terlipat (ikon saja) sebagai
     default desktop; pilihan pengguna diingat oleh assets/js/sip-shell.js.
     Di <=991px sidebar menjadi off-canvas dan kelas `sidebar-open` menggesernya masuk. --}}
<body class="sidebar-collapse">
    <a class="sip-skip-link" href="#main-content">Lewati ke konten</a>
    <div class="wrapper">

        <!-- Sidebar -->
        <aside class="main-sidebar elevation-4">
            <a href="{{ route('dashboard') }}" class="brand-link" aria-label="SIP — ke Dashboard" title="SIP — ke Dashboard">
                <span class="brand-text fw-light">SIP</span>
            </a>
            @include('partials.sidebar')
        </aside>
        <!-- /.sidebar -->

        <div class="content-wrapper">
            <!-- Navbar -->
            @include('partials.navbar')
            <!-- /.navbar -->

            <main id="main-content" tabindex="-1">
            <!-- Content Header (Page header) -->
            @include('partials.header_content')
            <!-- /.content-header -->

            <!-- Main content -->
            <section class="content">
                <div class="container-fluid">
                    @if (session()->has('error'))
                        <div class="alert alert-{{ session()->get('error') ? 'danger' : 'success' }} alert-dismissible fade show" role="alert">
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
                            <h3 class="h5 alert-heading"><i class="fas fa-{{ session()->get('error') ? 'ban' : 'check' }}"></i>
                                {{ session()->get('error') ? 'Error' : 'Success' }}</h3>
                            {{ session()->get('message') }}
                        </div>
                    @endif
                    @yield('content')
                </div><!-- /.container-fluid -->
            </section>
            <!-- /.content -->
            </main>

            <footer class="main-footer">
                <span><strong>Copyright &copy; 2023 <a href="#">Satria Muda Indonesia Komwil Jakarta Barat</a>.</strong>
                    All rights reserved.</span>
                <span class="d-none d-sm-inline-block"><b>Version</b> 1.1.0</span>
            </footer>
        </div>
        <!-- /.content-wrapper -->
    </div>
    <!-- ./wrapper -->

    <!-- jQuery (dipakai plugin: DataTables, Select2, Agora) -->
    <script src="{{ asset('assets') }}/plugins/jquery/jquery.min.js"></script>
    <!-- Bootstrap 5.3.0 -->
    <script src="{{ asset('assets') }}/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <!-- DataTables + integrasi Bootstrap 5 -->
    <script src="{{ asset('assets') }}/plugins/datatables/jquery.dataTables.min.js"></script>
    <script src="{{ asset('assets') }}/plugins/datatables-bs5/js/dataTables.bootstrap5.min.js"></script>
    <script src="{{ asset('assets') }}/plugins/datatables-responsive/js/dataTables.responsive.min.js"></script>
    <script src="{{ asset('assets') }}/plugins/datatables-responsive/js/responsive.bootstrap5.min.js"></script>
    <script src="{{ asset('assets') }}/plugins/datatables-buttons/js/dataTables.buttons.min.js"></script>
    <script src="{{ asset('assets') }}/plugins/datatables-buttons/js/buttons.bootstrap5.min.js"></script>
    <!-- SweetAlert2 -->
    <script src="{{ asset('assets') }}/plugins/sweetalert2/sweetalert2.min.js"></script>
    <!-- Select2 -->
    <script src="{{ asset('assets') }}/plugins/select2/js/select2.full.min.js"></script>
    <!-- Shell admin (toggle sidebar, treeview, pencarian menu) -->
    <script src="{{ asset('assets') }}/js/sip-shell.js?v={{ @filemtime(public_path('assets/js/sip-shell.js')) ?: '1' }}"></script>
    <script>
        $('.select2').select2({
            theme: 'bootstrap-5'
        })

        function delete_confirmation(e, event) {
            event.preventDefault()
            Swal.fire({
                title: 'Are you sure want to?',
                text: "Delete this!",
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#0069d9',
                cancelButtonColor: '#bd2130',
                confirmButtonText: 'Yes, delete it!'
            }).then((result) => {
                if (result.isConfirmed) {
                    $.ajax({
                        url: $(e).attr('href'),
                        data: {
                            _token: $('input[name="_token"]').val()
                        },
                        method: 'DELETE',
                        success: function(data) {
                            if (data.error) {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Sorry',
                                    text: data.message,
                                })
                                return
                            }
                            location.reload()
                        }
                    })
                }
            })
        }

        function appendParams(field, value) {
            url = ""
            if (countParams() == 0) {
                url += "?"
            } else {
                url += "&"
            }
            if (isParamExist(field)) {
                var url = new URL(window.location.href);
                var search_params = url.searchParams;

                // new value of "id" is set to "101"
                search_params.set(field, value);
                // change the search property of the main url
                url.search = search_params.toString();

                // the new url string
                var new_url = url.toString();
                window.location.href = new_url;
            } else {
                url += field + "=" + value
                window.location.href = window.location + url
            }
        }

        function getParams(name) {
            const queryString = window.location.search;
            const urlParams = new URLSearchParams(queryString);
            return urlParams.get(name)
        }

        function countParams() {
            var url = window.location.href;
            var matches = url.match(/[a-z\d]+=[a-z\d]+/gi);
            var count = matches ? matches.length : 0;
            console.log(count)
            return count
        }

        function isParamExist(field) {
            var url = window.location.href;
            if (url.indexOf('?' + field + '=') != -1)
                return true;
            else if (url.indexOf('&' + field + '=') != -1)
                return true;
            return false
        }

        function sortBy(e) {
            value = $('select[name="sort_by"]').find(":selected").val()
            if(value!=''){
              sort_type = $('input[name="sort_type"]:checked').val();
              appendParams("sort_by", value + ":" + sort_type)
            }
        }

        function perPage(e) {
            value = $(e).val()
            appendParams("per_page", value)
        }
    </script>
    @stack('scripts')
    @yield('script')
</body>

</html>
