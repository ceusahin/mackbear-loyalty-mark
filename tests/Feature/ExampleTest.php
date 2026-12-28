<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->artisan('migrate', ['--force' => true]);
        DB::table('users')->insert([
            'name' => 'Test Kullanıcı',
            'first_name' => 'Test',
            'last_name' => 'Kullanıcı',
            'username' => 'test',
            'password' => 'unused',
        ]);

        $response = $this->get('/');

        $response->assertRedirect('/giris');
    }
}
