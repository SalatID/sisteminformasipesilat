@can($permision."_edit")
<a class="link mx-1" aria-label="Ubah" title="Ubah" href="{{isset($src)?route($src.'.edit',[\Illuminate\Support\Facades\Crypt::encryptString($params??'')]):'#'}}" {{isset($target) ? 'data-bs-target='.route($target.'.edit',[\Illuminate\Support\Facades\Crypt::encryptString($params??'')]).' data-id='.\Illuminate\Support\Facades\Crypt::encryptString($params??'').' onclick=editData(this) ':'' }}><i class="fas fa-edit text-primary" aria-hidden="true"></i></a>
@endcan
@can($permision."_delete")
<a class="link mx-1" href="{{route(($src??($target??'')).'.destroy',[\Illuminate\Support\Facades\Crypt::encryptString($params??'')])}}" aria-label="Hapus" title="Hapus" onclick="delete_confirmation(this,event)"><i class="fas fa-trash text-danger" aria-hidden="true"></i></a>
@endcan
@can($permision."_show")
<a class="link mx-1" href="#" {{isset($target) ? 'data-bs-target='.route($target.'.show',[\Illuminate\Support\Facades\Crypt::encryptString($params??'')]).' aria-label="Lihat detail" title="Lihat detail" onclick="showDetail(this); return false;" ':'' }}><i class="fas fa-search text-success" aria-hidden="true"></i></a>
@endcan
