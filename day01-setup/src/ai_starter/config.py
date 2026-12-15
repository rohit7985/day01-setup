from pydantic import Field, SecretStr
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(
        env_file=".env",
        env_file_encoding="utf-8",
        extra="ignore",
    )

    app_env: str = Field(default="local")
    app_debug: bool = Field(default=False)
    app_port: int = Field(default=8000, ge=1024, le=65535)
    nvidia_api_key: SecretStr | None = Field(default=None)
    nvidia_base_url: str = Field(default="https://integrate.api.nvidia.com/v1")


def get_settings() -> Settings:
    return Settings()