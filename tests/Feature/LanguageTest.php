<?php

namespace Tests\Feature;

use App\Models\Register;
use App\Models\User;
use App\Support\Languages;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_everyone_starts_in_italian()
    {
        $this->assertSame('it', User::factory()->create()->refresh()->language);
        $this->get(route('pin.show'))->assertSee('<html lang="it"', false);
    }

    public function test_two_people_work_together_each_in_their_language()
    {
        $albanian = User::factory()->create(['language' => 'sq']);
        $italian = User::factory()->create();

        foreach ([[$albanian, 'sq', 'Fusha emri'], [$italian, 'it', 'Il campo nome'], [$albanian, 'sq', 'Fusha emri']] as [$user, $language, $error]) {
            $this->actingAs($user)->get(route('till.show'))->assertSee("<html lang=\"{$language}\"", false);
            $this->patch(route('profile.update'), ['email' => 'a@example.com'])->assertSessionHasErrors();
            $this->assertStringStartsWith($error, session('errors')->first('name'));
        }
    }

    public function test_the_language_is_saved_on_the_user_and_follows_them_on_another_device()
    {
        $user = User::factory()->pinOnly('246810')->create();

        $this->actingAs($user)->from(route('till.show'))
            ->put(route('language.update'), ['language' => 'sq'])
            ->assertRedirect(route('till.show'))
            ->assertPlainCookie(Languages::COOKIE, 'sq');

        $this->assertSame('sq', $user->refresh()->language);

        // Su un'altra cassa, dove si lavorava in italiano.
        $this->post(route('pin.change'));
        $this->withUnencryptedCookie(Languages::COOKIE, 'it')
            ->post(route('pin.store'), ['user_id' => $user->id, 'pin' => '246810'])
            ->assertPlainCookie(Languages::COOKIE, 'sq');
        $this->get(route('till.show'))->assertSee('<html lang="sq"', false);
    }

    public function test_changing_person_with_the_pin_changes_the_language_at_once()
    {
        $albanian = User::factory()->pinOnly('111222')->create(['language' => 'sq']);
        $italian = User::factory()->pinOnly('333444')->create();

        foreach ([[$albanian, '111222', 'sq'], [$italian, '333444', 'it'], [$albanian, '111222', 'sq']] as [$user, $pin, $language]) {
            $this->post(route('pin.store'), ['user_id' => $user->id, 'pin' => $pin])->assertRedirect(route('home'));
            $this->get(route('till.show'))->assertSee("<html lang=\"{$language}\"", false);
            $this->post(route('pin.change'));
        }
    }

    public function test_a_page_open_in_the_old_language_reloads_completely()
    {
        $user = User::factory()->create();
        $version = $this->actingAs($user)->get(route('till.show'))->inertiaPage()['version'];
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => $version];

        $this->get(route('till.show'), $headers)->assertOk();

        // Cambiata su un'altra cassa.
        $user->forceFill(['language' => 'sq'])->save();

        $this->get(route('till.show'), $headers)
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('till.show'));
    }

    public function test_touching_a_name_shows_the_pin_page_in_their_language()
    {
        $user = User::factory()->pinOnly('246810')->create(['language' => 'sq']);
        $register = Register::query()->orderByDesc('id')->firstOrFail();

        $this->get(route('pin.show', ['persona' => $user->id, 'cassa' => $register->id]))
            ->assertSee('<html lang="sq"', false)
            ->assertInertia(fn (Assert $page) => $page
                ->where('person_id', $user->id)
                ->where('register_id', $register->id));

        $this->post(route('pin.store'), ['user_id' => $user->id, 'pin' => '000000'])
            ->assertSessionHasErrors(['pin' => 'PIN-i nuk është i saktë.']);
    }

    public function test_the_language_chosen_on_the_pin_page_becomes_the_one_of_who_enters()
    {
        $user = User::factory()->pinOnly('246810')->create();
        $other = User::factory()->pinOnly('135791')->create();

        $this->put(route('language.update'), ['language' => 'sq', 'persona' => $user->id, 'cassa' => null])
            ->assertRedirect(route('pin.show', ['persona' => $user->id]));
        $this->get(route('pin.show', ['persona' => $user->id]))->assertSee('<html lang="sq"', false);
        $this->post(route('pin.store'), ['user_id' => $user->id, 'pin' => '246810']);

        $this->assertSame('sq', $user->refresh()->language);

        // La scelta è già stata usata: chi entra dopo tiene la sua.
        $this->post(route('pin.change'));
        $this->post(route('pin.store'), ['user_id' => $other->id, 'pin' => '135791']);
        $this->assertSame('it', $other->refresh()->language);
    }

    public function test_a_choice_left_on_the_pin_page_does_not_touch_who_comes_later()
    {
        $user = User::factory()->pinOnly('246810')->create();

        $this->put(route('language.update'), ['language' => 'sq']);
        $this->travel(3)->minutes();
        $this->post(route('pin.store'), ['user_id' => $user->id, 'pin' => '246810']);

        $this->assertSame('it', $user->refresh()->language);
        $this->get(route('till.show'))->assertSee('<html lang="it"', false);
    }

    public function test_the_language_can_be_chosen_on_the_password_page()
    {
        $user = User::factory()->create();

        $this->from(route('login'))->put(route('language.update'), ['language' => 'sq'])->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee('<html lang="sq"', false);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'sbagliata'])
            ->assertSessionHasErrors(['email' => 'Emaili ose fjalëkalimi nuk është i saktë.']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertSame('sq', $user->refresh()->language);
    }

    public function test_an_unknown_language_is_refused_and_an_old_one_becomes_italian()
    {
        $this->withUnencryptedCookie(Languages::COOKIE, '../it')->get(route('login'))->assertOk();

        $user = User::factory()->create(['language' => 'xx']);

        $this->actingAs($user)->get(route('till.show'))->assertSee('<html lang="it"', false);
        $this->put(route('language.update'), ['language' => 'xx'])->assertSessionHasErrors('language');
    }

    public function test_the_password_email_is_in_the_language_of_who_receives_it()
    {
        Notification::fake();
        $user = User::factory()->create(['language' => 'sq']);
        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, fn ($notification, $channels, $notifiable, $locale) => $locale === 'sq');
        app()->setLocale('sq');
        $this->assertSame('Vendos fjalëkalim të ri', (new ResetPassword('x'))->toMail($user)->actionText);
    }

    public function test_error_pages_follow_the_device_even_before_the_session()
    {
        $this->withUnencryptedCookie(Languages::COOKIE, 'sq')->get('/questa-pagina-non-esiste')
            ->assertNotFound()
            ->assertSee('Faqja nuk u gjet');
    }

    public function test_one_file_adds_a_language_and_what_is_missing_stays_italian()
    {
        $folder = storage_path('framework/testing/lang');
        File::copyDirectory(lang_path(), $folder);
        File::put("{$folder}/en.json", json_encode(['Il PIN non è corretto.' => 'Wrong PIN.', 'Vendite' => ''], JSON_THROW_ON_ERROR));

        try {
            app()->useLangPath($folder);
            app()->forgetInstance('translation.loader');
            app()->forgetInstance('translator');

            $this->assertSame(['it', 'en', 'sq'], Languages::codes());
            app()->setLocale('en');
            $this->assertSame('Wrong PIN.', __('Il PIN non è corretto.'));
            $this->assertSame('Vendite', __('Vendite'));
            $this->assertSame('Stampa', __('Stampa [menu]'));
            $this->assertSame('3 pezzi', trans_choice(':count pezzo|:count pezzi', 3));
            $this->assertSame('Il campo :attribute è obbligatorio.', __('validation.required'));

            // Un errore di battitura nel file non ferma il negozio.
            File::put("{$folder}/en.json", '{"Vendite": "Sales"');
            app()->forgetInstance('translator');
            app()->setLocale('en');
            $this->assertSame('Vendite', __('Vendite'));
        } finally {
            File::deleteDirectory($folder);
        }
    }

    public function test_plurals_and_days_in_albanian()
    {
        app()->setLocale('sq');

        $this->assertSame('1 etiketë', trans_choice(':count etichetta|:count etichette', 1));
        $this->assertSame('3 etiketa', trans_choice(':count etichetta|:count etichette', 3));
        $this->assertSame('e mërkurë', now()->setDate(2026, 12, 30)->translatedFormat('l'));
    }
}
