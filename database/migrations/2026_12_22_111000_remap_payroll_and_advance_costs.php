<?php

use App\Services\SystemCostRemap;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SystemCostRemap::class)->run();
    }

    public function down(): void
    {
        // Mapowanie zostaje na pozycjach rejestru.
    }
};
