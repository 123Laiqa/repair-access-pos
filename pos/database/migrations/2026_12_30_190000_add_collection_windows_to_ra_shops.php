<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { if(!Schema::hasColumn('ra_shops','collection_windows')) Schema::table('ra_shops',fn(Blueprint $t)=>$t->json('collection_windows')->nullable()); }
    public function down(): void { if(Schema::hasColumn('ra_shops','collection_windows')) Schema::table('ra_shops',fn(Blueprint $t)=>$t->dropColumn('collection_windows')); }
};
