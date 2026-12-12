<?php

namespace Tests\Feature;

use App\Models\DetailOrder;
use App\Models\Event;
use App\Models\Kategori;
use App\Models\Order;
use App\Models\Tiket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    public function test_admin_can_crud_categories(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.categories.store'), ['nama' => 'Olahraga'])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('kategoris', ['nama' => 'Olahraga']);

        $kategori = Kategori::where('nama', 'Olahraga')->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('admin.categories.update', $kategori->id), ['nama' => 'Musik'])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseHas('kategoris', ['id' => $kategori->id, 'nama' => 'Musik']);

        $this->actingAs($this->admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Musik');

        $this->actingAs($this->admin)
            ->delete(route('admin.categories.destroy', $kategori->id))
            ->assertRedirect(route('admin.categories.index'));

        $this->assertDatabaseMissing('kategoris', ['id' => $kategori->id]);
    }

    public function test_admin_can_crud_events_with_image_upload(): void
    {
        $kategori = Kategori::create(['nama' => 'Konser']);
        $uploadedFiles = [];

        try {
            $response = $this->actingAs($this->admin)->post(route('admin.events.store'), [
                'judul' => 'Festival Jazz Malam',
                'deskripsi' => 'Konser jazz tahunan.',
                'tanggal_waktu' => '2024-11-20 19:30:00',
                'lokasi' => 'Balai Kota',
                'kategori_id' => $kategori->id,
                'gambar' => UploadedFile::fake()->image('jazz.jpg', 400, 300),
            ]);

            $response->assertRedirect(route('admin.events.index'));

            $event = Event::where('judul', 'Festival Jazz Malam')->firstOrFail();
            $uploadedFiles[] = public_path('images/events/'.$event->gambar);
            $this->assertFileExists(public_path('images/events/'.$event->gambar));

            $this->actingAs($this->admin)
                ->get(route('admin.events.show', $event->id))
                ->assertOk()
                ->assertSee('Festival Jazz Malam');

            $this->actingAs($this->admin)
                ->put(route('admin.events.update', $event->id), [
                    'judul' => 'Festival Jazz 2024',
                    'deskripsi' => 'Konser jazz diperbarui.',
                    'tanggal_waktu' => '2024-11-21 20:00:00',
                    'lokasi' => 'Gedung Kesenian',
                    'kategori_id' => $kategori->id,
                    'gambar' => UploadedFile::fake()->image('jazz-new.png', 400, 300),
                ])
                ->assertRedirect(route('admin.events.index'));

            $event->refresh();
            $uploadedFiles[] = public_path('images/events/'.$event->gambar);
            $this->assertSame('Festival Jazz 2024', $event->judul);

            $this->actingAs($this->admin)
                ->delete(route('admin.events.destroy', $event->id))
                ->assertRedirect(route('admin.events.index'));

            $this->assertDatabaseMissing('events', ['id' => $event->id]);
        } finally {
            foreach ($uploadedFiles as $file) {
                if (File::exists($file)) {
                    File::delete($file);
                }
            }
        }
    }

    public function test_admin_can_crud_tickets(): void
    {
        $kategori = Kategori::create(['nama' => 'Workshop']);
        $event = Event::create([
            'user_id' => $this->admin->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Workshop Laravel',
            'deskripsi' => 'Belajar Laravel.',
            'tanggal_waktu' => '2024-11-01 09:00:00',
            'lokasi' => 'Lab Komputer',
            'gambar' => 'events/konser_rock.jpg',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.tickets.store'), [
                'event_id' => $event->id,
                'tipe' => 'reguler',
                'harga' => 100000,
                'stok' => 50,
            ])
            ->assertRedirect(route('admin.events.show', $event->id));

        $ticket = Tiket::where('event_id', $event->id)->firstOrFail();

        $this->actingAs($this->admin)
            ->put(route('admin.tickets.update', $ticket->id), [
                'tipe' => 'premium',
                'harga' => 250000,
                'stok' => 30,
            ])
            ->assertRedirect(route('admin.events.show', $event->id));

        $this->assertDatabaseHas('tikets', [
            'id' => $ticket->id,
            'tipe' => 'premium',
            'stok' => 30,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.tickets.destroy', $ticket->id))
            ->assertRedirect(route('admin.events.show', $event->id));

        $this->assertDatabaseMissing('tikets', ['id' => $ticket->id]);
    }

    public function test_admin_can_view_transaction_histories_and_detail(): void
    {
        $buyer = User::factory()->create(['name' => 'Budi Santoso', 'role' => 'user']);
        $kategori = Kategori::create(['nama' => 'Seminar']);
        $event = Event::create([
            'user_id' => $this->admin->id,
            'kategori_id' => $kategori->id,
            'judul' => 'Seminar AI',
            'deskripsi' => 'Membahas AI modern.',
            'tanggal_waktu' => '2024-10-12 10:00:00',
            'lokasi' => 'Auditorium',
            'gambar' => 'events/pameran_seni.jpg',
        ]);
        $ticket = Tiket::create([
            'event_id' => $event->id,
            'tipe' => 'premium',
            'harga' => 150000,
            'stok' => 20,
        ]);
        $order = Order::create([
            'user_id' => $buyer->id,
            'event_id' => $event->id,
            'order_date' => now(),
            'total_harga' => 300000,
        ]);
        DetailOrder::create([
            'order_id' => $order->id,
            'tiket_id' => $ticket->id,
            'jumlah' => 2,
            'subtotal_harga' => 300000,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.histories.index'))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Seminar AI');

        $this->actingAs($this->admin)
            ->get(route('admin.histories.show', $order->id))
            ->assertOk()
            ->assertSee('Seminar AI')
            ->assertSee('300.000');
    }
}
