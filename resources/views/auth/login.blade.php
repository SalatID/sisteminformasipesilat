@extends('layout.index_auth')
@section('title', 'Login')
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
            <p class="login-box-msg">Sign in to start your session</p>

            <form action="{{ route('proc.login') }}" method="post">
                @csrf
                <div class="mb-3">
                    <label for="inputEmail">Alamat email</label>
                    <input type="email" id="inputEmail" name="email" class="form-control {{ $errors->has('email') ? 'is-invalid' : '' }}"
                        placeholder="Enter email" aria-describedby="inputEmail-error" aria-invalid="true">
                    @if ($errors->has('email'))
                        <span id="inputEmail-error" class="error invalid-feedback">{{ $errors->first('email') }}</span>
                    @endif
                </div>
                <div class="mb-3">
                    <label for="inputPassword">Kata sandi</label>
                    <div class="input-group">
                    <input type="password" id="inputPassword" name="password" class="form-control {{$errors->has('password')?'is-invalid':''}}" placeholder="Kata sandi" aria-describedby="inputPassword-error" aria-invalid="true">
                        <span class="input-group-text" style="cursor: pointer;" onclick="togglePassword('inputPassword', 'togglePassword2')">
                        <i class="fas fa-eye" id="togglePassword2"></i>
                        </span>
                    @if($errors->has('password'))
                        <span id="inputPassword-error" class="error invalid-feedback d-block">{{ $errors->first('password') }}</span>
                    @endif
                    </div>
                </div>
                <div class="row">
                    <div class="col-8">
                        <p class="mb-1">
                            <a href="{{ route('forgot.password') }}">Lupa kata sandi</a>
                        </p>
                    </div>
                    <!-- /.col -->
                    <div class="col-4">
                        <button type="submit" class="btn btn-primary w-100">Masuk</button>
                    </div>
                    <!-- /.col -->
                </div>
            </form>
        </div>
    </div>
@endsection
