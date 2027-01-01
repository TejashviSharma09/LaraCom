<?php
namespace App\Mail;
use Illuminate\Mail\Mailable;
final class CommerceNotice extends Mailable {
    public function __construct(public string $label,public int $subjectId) {}
    public function build(): self {
        return $this->subject($this->label)->view('mail.commerce-notice');
    }
}
