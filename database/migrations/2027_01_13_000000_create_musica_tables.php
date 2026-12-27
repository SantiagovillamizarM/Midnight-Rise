<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Música: canciones subidas (privadas), listas por momento (entrenar, enfocarse, dormir…),
 * enlaces de Spotify / YouTube y las sesiones del temporizador de enfoque.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('songs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->string('artist', 120)->nullable();
            $table->string('album', 120)->nullable();
            $table->unsignedInteger('duration')->nullable(); // segundos
            $table->string('file', 80);                       // nombre dentro de musica/{user}
            $table->string('mime', 40);
            $table->unsignedBigInteger('size');
            $table->string('cover', 80)->nullable();
            $table->boolean('favorite')->default(false);
            $table->unsignedInteger('plays')->default(0);
            $table->timestamp('last_played_at')->nullable();
            $table->timestamps();
        });

        Schema::create('playlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('moment', 12)->default('otra'); // entrenar | enfocar | dormir | otra
            $table->string('color', 7);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('playlist_song', function (Blueprint $table) {
            $table->id();
            $table->foreignId('playlist_id')->constrained()->cascadeOnDelete();
            $table->foreignId('song_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->unique(['playlist_id', 'song_id']);
        });

        Schema::create('music_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('playlist_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 10);  // spotify | youtube
            $table->string('ref', 160);  // spotify: "playlist/ID" · youtube: "v=ID", "list=ID" o "v=ID&list=ID"
            $table->string('url', 500);
            $table->string('title', 150);
            $table->string('thumb', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('focus_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedSmallInteger('minutes');
            $table->timestamps();
            $table->index(['user_id', 'date']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('music_focus')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('music_focus'));
        Schema::dropIfExists('focus_sessions');
        Schema::dropIfExists('music_links');
        Schema::dropIfExists('playlist_song');
        Schema::dropIfExists('playlists');
        Schema::dropIfExists('songs');
    }
};
