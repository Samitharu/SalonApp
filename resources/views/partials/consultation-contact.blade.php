{{--
    After a consultation is booked: ask the customer to message the salon on WhatsApp.
    Pass $url: the chat link with the booking's details typed in, or null on the
    booking page, where booking.js fills it in (and shows the box) once booked.
--}}
@php
    $waReady = (bool) whatsapp_number();
    $phone = setting('salon_phone');
@endphp
<div class="wa-box" id="waBox"{{ $url === null ? ' hidden' : '' }}>
    <div class="wa-box-head">
        <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
        <div>
            <strong>Next step: message us on WhatsApp</strong>
            <div class="text-sm">Tell us your event date and share photos of looks you like. We’ll talk through the package and agree the price with you at the consultation.</div>
        </div>
    </div>
    @if($waReady)
        <a class="btn btn-success btn-block" id="waLink" href="{{ $url ?? whatsapp_url() }}" target="_blank" rel="noopener">
            <i class="fa-brands fa-whatsapp" aria-hidden="true"></i> Chat with us on WhatsApp
        </a>
    @elseif($phone)
        <div class="wa-box-section text-sm">Call us on <a href="tel:{{ normalize_phone($phone) }}">{{ $phone }}</a> to talk through the details.</div>
    @endif
</div>
