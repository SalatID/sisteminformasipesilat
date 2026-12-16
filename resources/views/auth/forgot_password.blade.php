@extends('layout.index_auth')
@section('title', 'Forgot Password')
@section('content')
    <div class="card">
        <div class="card-body login-card-body">
            @if ($errors->has('error'))
                <div class="alert alert-{{ $errors->first('error') ? 'danger' : 'success' }} alert-dismissible">
                    <button type="button" data-bs-dismiss="alert" class="btn-close" aria-label="Tutup"></button>
                    <h3 class="h5"><i class="icon fas fa-{{ $errors->first('error') ? 'ban' : 'check' }}"></i>
                        {{ $errors->first('error') ? 'Error' : 'Sucess' }}</h3>
                    {{ $errors->first('message') }}
                </div>
            @endif
            <p class="login-box-msg">Forgot Password</p>

            <form action="{{ route('proc.forgot.password') }}" method="post">
                @csrf
                <div class="mb-3">
                    <label for="inputEmail">Alamat email</label>
                    <input type="email" id="inputEmail" name="email" class="form-control {{ $errors->has('email') ? 'is-invalid' : '' }}"
                        placeholder="Email" aria-describedby="inputEmail-error" aria-invalid="true" required>
                    @if ($errors->has('email'))
                        <span id="inputEmail-error" class="error invalid-feedback">{{ $errors->first('email') }}</span>
                    @endif
                </div>
                <div class="row">
                    <!-- /.col -->
                    <div class="col-12 justify-content-between">
                        <button type="submit" class="btn btn-success w-100">Verify</button>
                        <p class="mb-1">
                            <a href="{{ route('login') }}">Login</a>
                        </p>
                    </div>
                    <!-- /.col -->
                </div>
            </form>

            {{-- <div class="social-auth-links text-center mb-3">
        <p>- OR -</p>
        <a href="#" class="btn w-100 btn-primary">
          <i class="fab fa-facebook me-2"></i> Sign in using Facebook
        </a>
        <a href="#" class="btn w-100 btn-danger">
          <i class="fab fa-google-plus me-2"></i> Sign in using Google+
        </a>
      </div> --}}
            <!-- /.social-auth-links -->


            {{-- <p class="mb-0">
        <a href="register.html" class="text-center">Register a new membership</a>
      </p> --}}
        </div>

    </div>
@endsection
