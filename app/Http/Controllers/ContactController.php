<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AnalyticsEventType;
use App\Enums\ContactTopic;
use App\Http\Requests\StoreContactMessageRequest;
use App\Mail\ContactMessageReceived;
use App\Models\ArtPiece;
use App\Models\ContactMessage;
use App\Models\User;
use App\Services\AnalyticsEventRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public contact form. Messages are saved for the admins' Messages
 * page, and emailed to them too once outgoing mail is set up.
 */
final class ContactController extends Controller
{
    /**
     * ?piece=12 (the piece page's "Ask about this piece" link) fills in
     * which piece the message is about, if visitors can see it.
     */
    public function show(Request $request): Response
    {
        $piece = $request->filled('piece')
            ? ArtPiece::visibleToPublic()->find($request->integer('piece'))
            : null;

        return Inertia::render('gallery/Contact', [
            'piece' => $piece === null ? null : ['id' => $piece->id, 'name' => $piece->name, 'url' => $piece->publicUrl()],
            'topics' => ContactTopic::options(),
            // A question the chat couldn't answer, to start the message with.
            'question' => Str::limit($request->string('question')->trim()->value(), 500, ''),
        ]);
    }

    public function store(StoreContactMessageRequest $request, AnalyticsEventRecorder $analytics): RedirectResponse
    {
        $message = ContactMessage::create([
            'name' => $request->string('name')->value(),
            'email' => $request->string('email')->value(),
            'topic' => ContactTopic::from($request->string('topic')->value()),
            'art_piece_id' => $request->filled('art_piece_id') ? $request->integer('art_piece_id') : null,
            'message' => $request->string('message')->value(),
        ]);

        /*
         * Only that a message was sent (and about which piece): no name,
         * email or text goes into analytics.
         */
        $analytics->record($request, AnalyticsEventType::ContactSent, [
            'visitor_id' => $request->filled('visitor_id') ? $request->string('visitor_id')->value() : null,
            'path' => '/contact',
            'art_piece_id' => $message->art_piece_id,
        ]);

        Mail::to(User::all())->queue(new ContactMessageReceived($message));

        /*
         * The page shows its own "sent" confirmation (public pages have no
         * toasts).
         */
        return redirect()->route('contact');
    }
}
