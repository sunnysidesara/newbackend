<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // Create admin user
        User::updateOrCreate(
            ['email' => 'admin@ventura.com'],
            [
                'name' => 'Admin',
                'email' => 'admin@ventura.com',
                'password' => Hash::make('admin123'),
                'role' => 'innovator',
                'is_admin' => true,
            ]
        );
        
        // Create a regular user (optional)
        User::updateOrCreate(
            ['email' => 'user@ventura.com'],
            [
                'name' => 'Test User',
                'email' => 'user@ventura.com',
                'password' => Hash::make('user123'),
                'role' => 'investor',
                'is_admin' => false,
            ]
        );
        
        $this->command->info('Admin user created: admin@ventura.com / admin123');
        $this->command->info('Test user created: user@ventura.com / user123');
    }
}