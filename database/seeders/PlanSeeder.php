<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Plan\Slug;
use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        Plan::updateOrCreate(
            ['slug' => Slug::Channels],
            [
                'name' => 'Socials',
                'stripe_monthly_price_id' => env('STRIPE_CHANNELS_MONTHLY'),
                'stripe_yearly_price_id' => null,
                'workspace_limit' => null,
                'included_channels' => 5,
                'bills_extra_channels' => true,
                'sort' => 0,
                'is_archived' => false,
            ],
        );

        Plan::updateOrCreate(
            ['slug' => Slug::Socials],
            [
                'name' => 'Socials',
                'stripe_monthly_price_id' => env('STRIPE_SOCIALS_MONTHLY'),
                'stripe_yearly_price_id' => env('STRIPE_SOCIALS_YEARLY'),
                'workspace_limit' => 1,
                'included_channels' => 30,
                'bills_extra_channels' => false,
                'sort' => 1,
                'is_archived' => true,
            ],
        );

        Plan::updateOrCreate(
            ['slug' => Slug::Workspaces],
            [
                'name' => 'Workspaces',
                'stripe_monthly_price_id' => env('STRIPE_WORKSPACES_MONTHLY'),
                'stripe_yearly_price_id' => env('STRIPE_WORKSPACES_YEARLY'),
                'workspace_limit' => null,
                'included_channels' => 30,
                'bills_extra_channels' => false,
                'sort' => 2,
                'is_archived' => true,
            ],
        );

        Plan::updateOrCreate(
            ['slug' => Slug::Workspace],
            [
                'name' => 'Workspace',
                'stripe_monthly_price_id' => env('STRIPE_WORKSPACE_MONTHLY'),
                'stripe_yearly_price_id' => env('STRIPE_WORKSPACE_YEARLY'),
                'workspace_limit' => 1,
                'included_channels' => 30,
                'bills_extra_channels' => false,
                'sort' => 3,
                'is_archived' => true,
            ],
        );
    }
}
