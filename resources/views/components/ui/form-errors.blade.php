@if ($errors->any())
  <div class="alert alert-danger" data-form-errors>
    @foreach (array_unique($errors->all()) as $message)
      <div>{{ $message }}</div>
    @endforeach
  </div>
@endif
