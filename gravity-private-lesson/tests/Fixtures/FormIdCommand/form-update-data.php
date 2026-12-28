<?php

namespace Tests\Fixtures\FormIdCommand;

final class FormUpdateData
{
    private const PREIMAGE_A_GZIP_BASE64 =
        'H4sIAAAAAAACA83by26jMBQG4H2eImIdVcF35hlmMVKX1ahywG2sIYBsE7WK'
        . '+u5DsmiDZuSZDZw/q3CR/Afscz4l4bLZTq9iX3zbXm5vb5u+mbY5333tS'
        . 'T61btpZPL536eiSr7c/gj/b5LbfXYx9V9yd/OJd28Tp7KfPfdfXZbb1NZB'
        . 'Uuz+PpPfhNt4xndriL8dbe3DtPNBt2GJ26sfuvxKUrMpEiK51dVo+BN8jh'
        . 'CgRQjCEEBwgBDOZEIN9dYtHqHKrs7On5RPkJoM7Wb98fZC5CMOx75a/CCZ'
        . 'XobrxdHBhhSUhqCt1JcnXgybvVvt8o6iTn/XjZVLokrouSIACrXO3Irm3F'
        . 'VpEKQEugyAvkFoitGsOsDJFSV2hsmpZa0py6qtgcoui7rvouhWmJEIISe6G'
        . 'bJFcp05zSe7YMmf56F87m8awAujpFcfoGcchGMfoHccQIMfoJccRJMcAKMc'
        . 'QLMchLMcAMIegOUbPOQbhOQYBOkYvOkZPOg5AOgZiOkFvOkFvOglhOkFvOo'
        . 'FgOkFvOolgOgFgOoFgOonx/Ry96QSC6QS96QSE6QSE6QS96QS96SSA6QSI'
        . '6RS96RS96TSE6RS96RSC6RS96TSC6RSA6RSC6TSE6RS96RSC6RS96RSE6RS'
        . 'E6RS96RS96TSA6RSI6Qy96Qy96SoI0xl60xkE0xl601UIpjMApjMIpqsgTG'
        . 'foTWcQTGcA/koHYToDYTpDbzpDb7oKwHQGxHQVI//plf9jPtjg7PLOr8j/'
        . '5MlK6ltRMg3QO0ueWxpD6JtxlWf4NEQKA5BCm2zvGocVZkW2Zqc+2TUe9'
        . 'ZUItMyFqI+u/nXo35a/Hdn2lYIf3HMdXONTbUOzfJzcYrVNE1yMK2CXuoc'
        . 'Ys1yCz62fd4/r+/hsp2l/vg6Qwujmh1Kw8TgdebFtdJu7z1GcXYjXxTKN'
        . 'yh/KB1ZsPja/ARStiRZQQAAA';

    public static function privateMetadata(): array
    {
        return require self::repositoryRoot()
            . '/gravity-private-lesson/build/form/fields_meta.php';
    }

    public static function privateExportBytes(): string
    {
        return self::read(
            self::repositoryRoot()
                . '/gravity-private-lesson/build/form/private-lesson-autogen.json'
        );
    }

    public static function groupExportBytes(): string
    {
        return self::read(
            self::repositoryRoot()
                . '/gravity-group-lesson/build/form/group-lesson-autogen.json'
        );
    }

    public static function assertProvenance(): void
    {
        $manifestPath = __DIR__ . '/form-update-provenance.json';
        $manifest = json_decode(self::read($manifestPath), true);
        if (!is_array($manifest)) {
            throw new \RuntimeException('Invalid form update provenance manifest.');
        }

        foreach ($manifest as $fixture) {
            $path = self::repositoryRoot() . '/' . $fixture['path'];
            if (!hash_equals($fixture['sha256'], hash_file('sha256', $path))) {
                throw new \RuntimeException(
                    'Form update fixture provenance mismatch: ' . $fixture['path']
                );
            }
        }
    }

    public static function canonicalForm(array $form): array
    {
        unset($form['date_created'], $form['date_updated'], $form['version']);
        return self::canonicalValue($form);
    }

    public static function preimageABytes(): string
    {
        $compressed = base64_decode(self::PREIMAGE_A_GZIP_BASE64, true);
        $bytes = is_string($compressed) ? gzdecode($compressed) : false;
        if (!is_string($bytes)
            || hash('sha256', $bytes)
                !== 'ccec5abea19f9dc50382d7fea8de928f142deaeb7ee81e3bf6dfcbbf3c12c161'
        ) {
            throw new \RuntimeException('Invalid frozen preimage A fixture.');
        }
        return $bytes;
    }

    private static function repositoryRoot(): string
    {
        return dirname(__DIR__, 4);
    }

    private static function read(string $path): string
    {
        $bytes = file_get_contents($path);
        if (!is_string($bytes)) {
            throw new \RuntimeException('Unable to read form update fixture.');
        }
        return $bytes;
    }

    private static function canonicalValue($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        $isList = array_keys($value) === range(0, count($value) - 1);
        if (!$isList) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalValue($item);
        }
        return $value;
    }
}
