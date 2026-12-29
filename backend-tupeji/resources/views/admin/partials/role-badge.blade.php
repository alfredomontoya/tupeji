@php($roleClass = match ($slug) {
    'admin' => 'badge-role-admin',
    'bsisa' => 'badge-role-bsisa',
    'ruat' => 'badge-role-ruat',
    'diprove' => 'badge-role-diprove',
    'deuda' => 'badge-role-deuda',
    default => 'badge-role-default',
})
<span class="badge {{ $roleClass }}">{{ $slug }}</span>
