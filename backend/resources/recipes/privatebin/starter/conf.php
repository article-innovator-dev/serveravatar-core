;<?php http_response_code(403); /*
; Settings of this PrivateBin. Everything not listed here keeps PrivateBin's default:
; https://github.com/PrivateBin/PrivateBin/wiki/Configuration
; Restart the application after a change.

[main]
name = "PrivateBin"

; Visitors may choose a language.
languageselection = true

; Allow files to be attached to a note.
fileupload = false

[expire]
; How long a note is kept when the visitor chooses nothing.
default = "1week"

[traffic]
; Seconds a visitor has to wait between two new notes.
limit = 10

; The visitor's address, as the panel's web server passes it on.
header = "X_REAL_IP"

[model]
class = Filesystem

[model_options]
dir = PATH "data"
;*/
