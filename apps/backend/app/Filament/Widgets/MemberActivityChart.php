<?php

namespace App\Filament\Widgets;

use Illuminate\Support\Facades\DB;

class MemberActivityChart extends OperationsChart
{
    protected const ROLES = ['brand_admin', 'moderator'];

    protected static ?int $sort = 20;

    protected ?string $heading = 'Member activity';

    protected ?string $description = 'New accounts and profiles submitted for review';

    protected function series(int $brand): array
    {
        return [
            ['Registrations', DB::table('users')->where('brand_id', $brand), 'created_at', '#884669', false],
            ['Profile submissions', DB::table('profiles')->where('brand_id', $brand), 'submitted_at', '#bd8253', false],
        ];
    }
}
