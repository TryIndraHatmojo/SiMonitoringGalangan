<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove the table left on databases that were migrated before passkeys were removed.
     */
    public function up(): void
    {
        Schema::dropIfExists('passkeys');
    }
};
