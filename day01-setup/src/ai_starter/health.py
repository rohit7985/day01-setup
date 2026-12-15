from ai_starter.config import get_settings


def build_health_report() -> dict[str, object]:
    settings = get_settings()
    has_nvidia_key = bool(
        settings.nvidia_api_key and settings.nvidia_api_key.get_secret_value().strip()
    )
    return {
        "status": "ok",
        "env": settings.app_env,
        "debug": settings.app_debug,
        "port": settings.app_port,
        "nvidia_base_url": settings.nvidia_base_url,
        "has_nvidia_key": has_nvidia_key,
    }


if __name__ == "__main__":
    print(build_health_report())