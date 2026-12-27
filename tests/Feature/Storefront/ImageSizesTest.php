<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\User;
use App\Support\ImageSizes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MakesOrders;
use Tests\TestCase;

class ImageSizesTest extends TestCase
{
    use MakesOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        ImageSizes::flush();
    }

    /** A picture with enough detail that smaller copies really are smaller. */
    private function photo(int $width, int $height, string $type = 'jpeg'): string
    {
        $image = imagecreatetruecolor($width, $height);
        mt_srand(7);

        for ($i = 0; $i < 900; $i++) {
            imagefilledellipse($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(5, 160), mt_rand(5, 160), mt_rand(0, 0xFFFFFF));
        }

        ob_start();
        $type === 'jpeg' ? imagejpeg($image, null, 95) : imagepng($image);

        return (string) ob_get_clean();
    }

    public function test_copies_keep_the_shape_and_the_upload_stays_untouched(): void
    {
        Storage::disk('public')->put('products/a.jpg', $photo = $this->photo(1200, 900));
        $this->assertNull(ImageSizes::make('products/a.jpg'));

        $this->assertSame($photo, Storage::disk('public')->get('products/a.jpg'));
        $copies = ImageSizes::copies('products/a.jpg');
        $this->assertSame([160, 320, 480, 640, 960, 1200], $copies['widths']);

        foreach (array_filter(Storage::disk('public')->allFiles('sized'), fn ($file) => str_ends_with($file, '.webp')) as $file) {
            [$w, $h, $type] = getimagesize(Storage::disk('public')->path($file));
            $this->assertSame(IMAGETYPE_WEBP, $type);
            $this->assertEqualsWithDelta(4 / 3, $w / $h, 0.01);
            $this->assertLessThan(strlen($photo), Storage::disk('public')->size($file));
        }

        $this->assertStringContainsString(' srcset="', (string) image_sizes('products/a.jpg', '300px'));
        $this->assertStringContainsString('320w', ImageSizes::srcset('products/a.jpg'));
    }

    public function test_pictures_that_could_look_wrong_are_shown_as_uploaded(): void
    {
        $disk = Storage::disk('public');
        $photo = $this->photo(800, 800);
        $profile = 'ICC_PROFILE'."\0\1\1".str_repeat("\0", 60).'Display P3';
        $disk->put('p3.jpg', substr($photo, 0, 2)."\xFF\xE2".pack('n', strlen($profile) + 2).$profile.substr($photo, 2));
        $disk->put('fake.jpg', '<?php echo 1; ?>');
        $disk->put('dot.png', $this->photo(20, 20, 'png'));

        $this->assertSame('special colour profile', ImageSizes::make('p3.jpg'));
        $this->assertSame('not a picture', ImageSizes::make('fake.jpg'));
        $this->assertSame('', (string) image_sizes('p3.jpg', '100px'));
        $this->assertSame('', (string) image_sizes(null, '100px'));
        $this->assertSame('', (string) image_sizes('missing.jpg', '100px'));
    }

    public function test_uploading_replacing_and_deleting_a_category_picture_keeps_the_copies_in_step(): void
    {
        $this->actingAs($this->admin());
        $file = fn () => UploadedFile::fake()->createWithContent('c.jpg', $this->photo(900, 900));
        $data = ['name' => 'Oils', 'slug' => 'oils', 'status' => 'active'];
        $this->post('/admin/catalog/categories', $data + ['image' => $file()])->assertSessionHasNoErrors();
        $category = Category::where('slug', 'oils')->firstOrFail();
        $first = $category->image;
        $this->assertNotNull(ImageSizes::copies($first));

        $this->put('/admin/catalog/categories/'.$category->id, $data + ['image' => $file()])->assertSessionHasNoErrors();
        ImageSizes::flush();
        $second = $category->fresh()->image;
        $this->assertNotSame($first, $second);
        $this->assertNull(ImageSizes::copies($first));
        $this->assertNotNull(ImageSizes::copies($second));

        // Only the copies of the current picture are left.
        $this->assertCount(1, array_filter(Storage::disk('public')->allFiles('sized'), fn ($name) => str_ends_with($name, '.json')));
    }

    public function test_the_command_fills_in_missing_copies_once_and_removes_leftovers(): void
    {
        Storage::disk('public')->put('products/1/a.jpg', $this->photo(700, 700));
        $this->artisan('images:sizes', ['--dry-run' => true])->expectsOutputToContain('1 pictures have no smaller copies');
        $this->assertSame([], Storage::disk('public')->allFiles('sized'));
        $this->artisan('images:sizes')->expectsOutputToContain('Copies made for 1 pictures');
        $this->artisan('images:sizes')->expectsOutputToContain('Copies made for 0 pictures');

        Storage::disk('public')->delete('products/1/a.jpg');
        ImageSizes::flush();
        $this->artisan('images:sizes')->expectsOutputToContain('1 leftover');
        $this->assertSame([], Storage::disk('public')->allFiles('sized'));
    }

    public function test_the_shop_offers_the_copies_to_the_browser(): void
    {
        $variant = $this->variant();
        Storage::disk('public')->put('products/x.jpg', $this->photo(1000, 1000));
        $variant->images()->create(['image' => 'products/x.jpg', 'media_type' => 'image', 'is_primary' => true, 'sort_order' => 0]);
        ImageSizes::make('products/x.jpg');

        $this->get('/shop')->assertOk()->assertSee('320w', false)->assertSee('sizes="(max-width: 575px) 46vw', false);
        $this->get(route('products.show', $variant->product->slug))->assertOk()->assertSee('data-srcset="', false)->assertSee('960w', false);
        $this->actingAs(User::factory()->create())->post(route('cart.items.store'), ['variant_id' => $variant->id, 'product_variant_id' => $variant->id, 'quantity' => 1]);
        $this->get('/shopping-cart')->assertOk()->assertSee('sizes="96px"', false);
    }
}
