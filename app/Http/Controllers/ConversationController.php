<?php

namespace App\Http\Controllers;

use App\Chat\StartAnswer;
use App\Http\Requests\AskQuestionRequest;
use App\Models\Conversation;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;

class ConversationController extends Controller
{
    /**
     * A new conversation with its first question. Redirects to the conversation's URL, which
     * polls until the answer is in.
     */
    public function store(AskQuestionRequest $request, Subject $subject): RedirectResponse
    {
        $conversation = Conversation::create(['subject_id' => $subject->id]);

        StartAnswer::for($conversation, $request->question());

        return to_route('subjects.conversations.show', [$subject, $conversation]);
    }
}
