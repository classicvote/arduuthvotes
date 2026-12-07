@component('mail::message')
<div style="text-align:center;padding:8px 0 18px;">
    <img src="{{ asset('images/logo.png') }}" alt="ARD-UUTH" style="width:72px;height:72px;object-fit:contain;">
    <div style="color:#004C3B;font-size:20px;font-weight:800;margin-top:8px;">ARD-UUTH</div>
</div>

# Password updated successfully

Dear {{ $user->fullName() }},

Your ARD-UUTH election account password was changed successfully.

You may now sign in to the election portal and cast your vote during the official voting period.

@component('mail::button', ['url' => url('/')])
Visit Election Portal
@endcomponent

If you did not make this change, contact Election Support immediately.

Best regards,<br>
**ARD-UUTH Election Team**

---

<div style="text-align:center;color:#66716f;font-size:12px;">
ARD-UUTH · Association of Resident Doctors<br>
University of Uyo Teaching Hospital<br>
© {{ date('Y') }} ARD-UUTH. All rights reserved.
</div>
@endcomponent
