<?php

namespace App;

enum AdminAction: string
{
    case UserBlocked = 'user_blocked';
    case UserUnblocked = 'user_unblocked';
    case UserRoleChanged = 'user_role_changed';
    case UserDeleted = 'user_deleted';
    case UserRestored = 'user_restored';
    case UserCreated = 'user_created';
    case UserNoteUpdated = 'user_note_updated';
    case SettingsUpdated = 'settings_updated';
}
