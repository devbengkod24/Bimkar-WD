<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Kategori;
use App\Models\Order;
use App\Models\Tiket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuyerTicketingTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_lists_and_filters_events_by_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $catKonser = Kategori::create(['nama' => 'Konser']);
        $catWorkshop = Kategori::create(['nama' => 'Workshop']);

        $event1 = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $catKonser->id,
            'judul' => 'Konser Rock Nusantara',
            'deskripsi' => 'Konser musik rock.',
            'tanggal_waktu' => '2024-08-15 19:00:00',
            'lokasi' => 'Stadion Utama',
            'gambar' => 'events/konser_rock.jpg',
        ]);
        $event2 = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $catWorkshop->id,
            'judul' => 'Workshop UI Design',
            'deskripsi' => 'Belajar desain antarmuka.',
            'tanggal_waktu' => '2024-09-10 10:00:00',
            'lokasi' => 'Ruang Kreatif',
            'gambar' => 'events/pameran_seni.jpg',
        ]);

        Tiket::create(['event_id' => $event1->id, 'tipe' => 'reguler', 'harga' => 250000, 'stok' => 10]);
        Tiket::create(['event_id' => $event2->id, 'tipe' => 'reguler', 'harga' => 100000, 'stok' => 10]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Konser Rock Nusantara')
            ->assertSee('Workshop UI Design');

        $this->get('/?kategori='.$catKonser->id)
            ->assertOk()
            ->assertSee('Konser Rock Nusantara')
            ->assertDontSee('Workshop UI Design');
    }

    public function test_buyer_can_view_event_detail_and_checkout(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'user']);
        $kategori = Kategori::create(['nama' => 'Konser']);
        $event = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Konser Indie',
            'deskripsi' => 'Malam akustik.',
            'tanggal_waktu' => '2024-08-20 19:00:00',
            'lokasi' => 'Taman Budaya',
            'gambar' => 'events/konser_rock.jpg',
        ]);
        $reguler = Tiket::create(['event_id' => $event->id, 'tipe' => 'reguler', 'harga' => 100000, 'stok' => 5]);
        $premium = Tiket::create(['event_id' => $event->id, 'tipe' => 'premium', 'harga' => 250000, 'stok' => 2]);

        $this->get(route('events.show', $event))
            ->assertOk()
            ->assertSee('Konser Indie')
            ->assertSee('Login untuk Checkout');

        $response = $this->actingAs($buyer)->postJson(route('orders.store'), [
            'event_id' => $event->id,
            'items' => [
                ['tiket_id' => $reguler->id, 'jumlah' => 2],
                ['tiket_id' => $premium->id, 'jumlah' => 1],
            ],
        ]);

        $response->assertOk()
            ->assertJson(['ok' => true]);

        $orderId = $response->json('order_id');
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'user_id' => $buyer->id,
            'event_id' => $event->id,
            'total_harga' => 450000,
        ]);
        $this->assertDatabaseHas('detail_orders', [
            'order_id' => $orderId,
            'tiket_id' => $reguler->id,
            'jumlah' => 2,
            'subtotal_harga' => 200000,
        ]);
        $this->assertSame(3, $reguler->fresh()->stok);
        $this->assertSame(1, $premium->fresh()->stok);

        $this->actingAs($buyer)
            ->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Konser Indie');

        $this->actingAs($buyer)
            ->get(route('orders.show', $orderId))
            ->assertOk()
            ->assertSee('450.000');
    }

    public function test_checkout_rejects_insufficient_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create(['role' => 'user']);
        $kategori = Kategori::create(['nama' => 'Seminar']);
        $event = Event::create([
            'user_id' => $admin->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Seminar Nasional',
            'deskripsi' => 'Deskripsi',
            'tanggal_waktu' => '2024-09-01 10:00:00',
            'lokasi' => 'Auditorium',
            'gambar' => 'events/pameran_seni.jpg',
        ]);
        $ticket = Tiket::create(['event_id' => $event->id, 'tipe' => 'reguler', 'harga' => 50000, 'stok' => 2]);

        $this->actingAs($buyer)
            ->postJson(route('orders.store'), [
                'event_id' => $event->id,
                'items' => [
                    ['tiket_id' => $ticket->id, 'jumlah' => 5],
                ],
            ])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);

        $this->assertSame(2, $ticket->fresh()->stok);
        $this->assertSame(0, Order::count());
    }
}
