<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ListIsps extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'isp:list';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List all ISPs in the database';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $isps = \App\Models\Isp::all();

        if ($isps->isEmpty()) {
            $this->info('No ISPs found in the database.');
            return;
        }

        $this->info('ISPs in database:');
        $this->table(
            ['ID', 'Code', 'Name', 'Country', 'Active'],
            $isps->map(function ($isp) {
                return [
                    $isp->id,
                    $isp->code,
                    $isp->name,
                    $isp->country?->name ?? 'N/A',
                    $isp->is_active ? 'Yes' : 'No',
                ];
            })
        );
    }
}
