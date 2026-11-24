<?php

it('returns the API metadata', function () {
    $this->getJson('/api/metadata')
        ->assertOk()
        ->assertJson([
            'name' => 'DAD Worksheet API',
            'version' => '0.0.1',
        ]);
});
