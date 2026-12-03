<?php

namespace Tests\Feature;

use App\Filament\Resources\ClientResource\Pages\EditClient;
use App\Filament\Resources\ClientResource\RelationManagers\PetsRelationManager;
use App\Models\Client;
use App\Models\Pet;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Tables\Actions\CreateAction;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The pet programme flags (biome_balance, is_subscriber) must be settable on EVERY
 * pet-create surface, not just PetResource. They live in the shared
 * PetProfileFields::flags() so the client-hub pets relation manager and the report
 * wizard's pet create-option form render and persist them too. This covers the
 * client-context create path end-to-end.
 */
class ClientPetFlagsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);

        $this->actingAs(User::create([
            'name' => 'Admin', 'email' => 'admin'.uniqid().'@e.com', 'password' => bcrypt('x'), 'role' => User::ROLE_ADMIN,
        ]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_pet_created_from_the_client_profile_persists_both_programme_flags(): void
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'owner'.uniqid().'@e.com']);

        Livewire::test(PetsRelationManager::class, [
            'ownerRecord' => $client,
            'pageClass' => EditClient::class,
        ])
            ->callTableAction(CreateAction::class, data: [
                'name' => 'Lola',
                'biome_balance' => true,
                'is_subscriber' => true,
            ])
            ->assertHasNoTableActionErrors();

        $pet = $client->pets()->firstOrFail();
        $this->assertSame('Lola', $pet->name);
        $this->assertTrue((bool) $pet->biome_balance, 'biome_balance should persist from the client-context form');
        $this->assertTrue((bool) $pet->is_subscriber, 'is_subscriber should persist from the client-context form');
    }

    public function test_flags_default_off_when_left_unset(): void
    {
        $client = Client::create(['name' => 'Owner', 'email' => 'owner'.uniqid().'@e.com']);

        Livewire::test(PetsRelationManager::class, [
            'ownerRecord' => $client,
            'pageClass' => EditClient::class,
        ])
            ->callTableAction(CreateAction::class, data: ['name' => 'Rufus'])
            ->assertHasNoTableActionErrors();

        $pet = $client->pets()->firstOrFail();
        $this->assertFalse((bool) $pet->biome_balance);
        $this->assertFalse((bool) $pet->is_subscriber);
    }
}
