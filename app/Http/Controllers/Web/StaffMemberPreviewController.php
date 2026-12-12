<?php

namespace App\Http\Controllers\Web;

use App\Modules\Profile\StaffMemberPreview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StaffMemberPreviewController
{
    public function stop(Request $request, StaffMemberPreview $preview): RedirectResponse
    {
        return $preview->stop($request);
    }
}
