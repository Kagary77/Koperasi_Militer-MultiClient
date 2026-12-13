@if (Route::has('customer.logout'))
    <form method="POST" action="{{ route('customer.logout') }}">
        @csrf
        ...
    </form>
@elseif (Route::has('logout'))
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        ...
    </form>
@endif